<?php

namespace App\Services;

use App\Http\Middleware\EnsureAppInstalled;
use App\Http\Middleware\RequireOpenTill;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Group;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\SavingsAccount;
use App\Models\User;
use App\Support\VicobaRules;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Pipeline;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * One person does it, another agrees. The idea is Apache Fineract's: the request itself is kept,
 * tried out and undone, then run again in the name of the person who made it once somebody agrees.
 */
class Approvals
{
    public const SETTING = 'approvals';

    /** What the maker's browser sends that is not part of the work. */
    private const NOT_WORK = ['_token', '_method', SaveOnce::FIELD];

    private bool $running = false;

    private ?User $checker = null;

    public function __construct(private readonly Router $router, private readonly Signings $signings) {}

    /** @return array<string, array{label: string, amount?: string, for?: string}> */
    public static function actionsFor(?Institution $institution): array
    {
        $kind = $institution?->isInsurer() ? 'insurers' : 'lenders';

        return array_filter(config('approvals'), fn (array $action) => ($action['for'] ?? $kind) === $kind && ! ($action['always'] ?? false));
    }

    /** @return array<string, float> Route name => amount from which a second person is needed. */
    public static function rules(int $institutionId): array
    {
        return array_map('floatval', json_decode((string) InstitutionSetting::getValue($institutionId, self::SETTING), true) ?: []);
    }

    public function isNeeded(Request $request, ?Institution $institution): bool
    {
        $action = $request->route()?->getName();
        if ($this->running || ! $institution || ! isset(config('approvals')[$action])) {
            return false;
        }
        if ($this->isAlwaysNeeded($request, config('approvals')[$action], $institution)) {
            return true;
        }
        $from = self::rules($institution->id)[$action] ?? null;
        $field = config('approvals')[$action]['amount'] ?? null;

        return $from !== null && ($field === null || (float) $request->input($field) >= $from);
    }

    /**
     * Some work is never for one person alone, whatever the institution chose.
     *
     * @param  array<string, mixed>  $action
     */
    private function isAlwaysNeeded(Request $request, array $action, Institution $institution): bool
    {
        // Where one person does everything there is nobody to ask; what was done stays in the audit trail.
        if (isset($action['when']) && ! $this->isCase($action['when'], $request)) {
            return false;
        }
        if (($action['always'] ?? null) === 'possible') {
            return $request->user() !== null && $this->someoneElse($request->user(), $institution->id);
        }
        $account = $request->route('account');

        return ($action['always'] ?? false) || (($action['asleep'] ?? false) && $account instanceof SavingsAccount && $account->isWatched());
    }

    private function isCase(string $case, Request $request): bool
    {
        $group = $request->route('group');

        return $case === 'rules_of_running_group' && $group instanceof Group && $group->isRunning()
            && array_intersect_key(VicobaRules::changes($group, VicobaRules::fromRequest($request, $request->only(VicobaRules::OF_MONEY))), array_flip(VicobaRules::OF_MONEY)) !== [];
    }

    /** Whether the work going on now is one a second person just agreed to. */
    public function isRunning(): bool
    {
        return $this->running;
    }

    /** Who agreed to the work going on now. */
    public function checker(): ?User
    {
        return $this->checker;
    }

    /** @return bool Whether anybody else can agree to what this person does. */
    public function someoneElse(User $maker, int $institutionId): bool
    {
        return User::where('institution_id', $institutionId)->where('is_active', true)->whereKeyNot($maker->id)->with('roles')->get()
            ->contains(fn (User $user) => Gate::forUser($user)->allows('approvals.decide'));
    }

    /**
     * Try the work out so that mistakes are shown to the person who made them, undo it, and keep it for the second person.
     *
     * @param  callable(): Response  $work
     */
    public function hold(Request $request, Institution $institution, callable $work): Response
    {
        $maker = $request->user();
        if (! $this->someoneElse($maker, $institution->id)) {
            return back()->withInput()->withErrors(['general' => 'This needs a second person, and nobody else here can agree to it. Add a director or an accountant.']);
        }

        if ($this->signings->isOn('approval', $institution->id)) {
            try {
                $this->signings->ensureCanSign($maker, $institution->id);
            } catch (\DomainException $problem) {
                return back()->withInput()->withErrors(['general' => $problem->getMessage()]);
            }
        }

        DB::beginTransaction();
        try {
            $response = $work();
        } finally {
            DB::rollBack();
        }
        if ($this->failure($response) !== null) {
            return $response;
        }
        $request->session()->forget(['success', 'info']);

        $action = $request->route()->getName();
        $field = config('approvals')[$action]['amount'] ?? null;
        $input = $request->except(self::NOT_WORK);
        $path = '/'.$request->path();
        $waiting = ApprovalRequest::where('institution_id', $institution->id)->where('status', ApprovalRequest::WAITING)->where('action', $action)->where('path', $path)->get();
        if ($waiting->contains(fn (ApprovalRequest $one) => $one->input == $input)) {
            return back()->with('info', 'This is already waiting for a second person.');
        }

        $held = DB::transaction(function () use ($institution, $action, $request, $path, $field, $input, $maker): ApprovalRequest {
            $held = ApprovalRequest::create([
                'institution_id' => $institution->id, 'action' => $action, 'method' => $request->method(), 'path' => $path,
                'from_path' => parse_url(url()->previous(), PHP_URL_PATH) ?: null, 'subject' => $this->subject($request),
                'amount' => $field ? (float) $request->input($field) : null, 'input' => $input, 'made_by' => $maker->id,
            ]);
            $this->signings->ask($held, $maker);

            return $held;
        });
        AuditLog::record('ASK', $held, $held->subject, 'Asked for a second person: '.$held->describe());
        app(Alerts::class)->approvalAsked($held);

        return back()->with('info', 'Sent. It takes effect when a second person agrees.');
    }

    /** @throws ValidationException when it can no longer be done; it then keeps waiting. */
    public function agree(ApprovalRequest $held, User $checker): void
    {
        DB::transaction(function () use ($held, $checker): void {
            $held = $this->lock($held);
            if ($held->made_by === $checker->id) {
                throw ValidationException::withMessages(['general' => 'You did this yourself. Somebody else has to agree.']);
            }
            if (! $held->maker?->is_active) {
                throw ValidationException::withMessages(['general' => 'The person who asked for this no longer has a login. Refuse it and do it again.']);
            }
            try {
                $this->signings->answer($held, $checker);
            } catch (\DomainException $problem) {
                throw ValidationException::withMessages(['general' => $problem->getMessage()]);
            }
            $held->update(['status' => 'Agreed', 'decided_by' => $checker->id, 'decided_at' => now()]);
            AuditLog::record('APPROVE', $held, $held->subject, 'Agreed to: '.$held->describe());

            if (($problem = $this->run($held)) !== null) {
                throw ValidationException::withMessages(['general' => 'It could not be done: '.$problem]);
            }
        });
        app(Alerts::class)->approvalDecided($held->refresh());
    }

    /** The second person refuses, or the person who asked takes it back. */
    public function refuse(ApprovalRequest $held, User $user, ?string $note): void
    {
        DB::transaction(function () use ($held, $user, $note): void {
            $held = $this->lock($held);
            $own = $held->made_by === $user->id;
            $held->update(['status' => $own ? 'Taken back' : 'Refused', 'decided_by' => $user->id, 'decided_at' => now(), 'note' => $note]);
            $this->signings->void('approval', $held, $own ? 'Taken back' : 'Refused: '.$note, $user);
            AuditLog::record('REJECT', $held, $held->subject, ($own ? 'Took back: ' : 'Refused: ').$held->describe());
        });
        app(Alerts::class)->approvalDecided($held->refresh());
    }

    private function lock(ApprovalRequest $held): ApprovalRequest
    {
        $held = ApprovalRequest::whereKey($held->id)->lockForUpdate()->firstOrFail();
        if ($held->status !== ApprovalRequest::WAITING) {
            throw ValidationException::withMessages(['general' => 'This has already been decided.']);
        }

        return $held;
    }

    /** Runs the kept request as the person who made it, with their rights as they are today. Returns what went wrong, if anything. */
    private function run(ApprovalRequest $held): ?string
    {
        $outer = request();
        $checker = Auth::user();
        $request = Request::create($held->path, $held->method, $held->input, [], [], ['REMOTE_ADDR' => $outer->ip(), 'HTTP_HOST' => $outer->getHttpHost(), 'HTTPS' => $outer->isSecure() ? 'on' : 'off', 'HTTP_USER_AGENT' => $outer->userAgent()]);
        $request->setLaravelSession($outer->session());
        $request->setUserResolver(fn () => Auth::user());
        $route = clone $this->router->getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);

        $this->running = true;
        $this->checker = $checker;
        Auth::setUser($held->maker);
        app()->instance('request', $request);
        try {
            $response = (new Pipeline(app()))->send($request)->through($this->ownMiddleware($route))->then(function () use ($request, $route) {
                $this->router->substituteBindings($route);
                $this->router->substituteImplicitBindings($route);

                return Router::toResponse($request, $route->run());
            });
        } finally {
            app()->instance('request', $outer);
            Auth::setUser($checker);
            $this->running = false;
            $this->checker = null;
        }

        $problem = $this->failure($response);
        if ($problem !== null) {
            $outer->session()->forget(['errors', 'error', 'success', '_old_input']);
        }

        return $problem;
    }

    /** @return list<string> The rules of the route itself; the session, sign-in and address checks belong to the person agreeing. */
    private function ownMiddleware(mixed $route): array
    {
        return array_values(array_filter($this->router->gatherRouteMiddleware($route), fn ($name) => is_string($name) && Str::startsWith($name, [
            Authorize::class, EnsureAppInstalled::class, RequireOpenTill::class,
        ])));
    }

    /** Controllers answer a refusal with a message in the session or an error page. */
    private function failure(Response $response): ?string
    {
        $new = session('_flash.new', []);
        if (in_array('errors', $new, true)) {
            return session('errors')->first();
        }
        if (in_array('error', $new, true)) {
            return (string) session('error');
        }
        if ($response->getStatusCode() >= 400) {
            return ($response->exception ?? null)?->getMessage() ?: 'the system answered with error '.$response->getStatusCode().'.';
        }

        return null;
    }

    private function subject(Request $request): ?string
    {
        foreach ($request->route()->parameters() as $record) {
            if ($record instanceof Model) {
                $number = collect(['loan_no', 'payment_no', 'account_no', 'deposit_no', 'client_no', 'transaction_no', 'receipt_no', 'journal_no', 'bill_no', 'description'])->map(fn (string $key) => $record->getAttribute($key))->first(fn ($value) => filled($value));

                return Str::limit(implode(' ', array_filter([$number, $record->client?->full_name ?? $record->loan?->client?->full_name ?? $record->employee?->full_name ?? null])), 200) ?: null;
            }
        }

        return $request->input('description') ?? $request->input('month');
    }
}
