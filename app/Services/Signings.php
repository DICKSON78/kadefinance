<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\BotMsp2Return;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\LoanGood;
use App\Models\PayrollSalary;
use App\Models\Role;
use App\Models\Signature;
use App\Models\Signing;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Papers that several people sign, one after the other. A signature stands for the exact words and figures its
 * owner saw: when these change, the round is void and signing starts again. What was signed is kept with a seal,
 * so that a change made outside the system shows.
 */
class Signings
{
    public const SETTING = 'signatures';

    // ---- What is signed here, and by whom

    /** @return array<string, array<string, mixed>> */
    public static function kindsFor(?Institution $institution): array
    {
        $kind = $institution?->isInsurer() ? 'insurers' : 'lenders';

        return array_filter(config('signings'), fn (array $one) => ($one['for'] ?? $kind) === $kind);
    }

    /** @return array<string, list<?string>> Kind => role of each step. */
    public static function rules(int $institutionId): array
    {
        return json_decode((string) InstitutionSetting::getValue($institutionId, self::SETTING), true) ?: [];
    }

    public function isOn(string $kind, ?int $institutionId = null): bool
    {
        $institutionId ??= Tenant::currentId();

        return $institutionId !== null && isset(self::rules($institutionId)[$kind]);
    }

    /** @return array<string, string> Roles that can be given a step: the standard ones and those the institution made. */
    public static function roles(Institution $institution): array
    {
        $codes = $institution->isInsurer() ? ['director', 'accountant', 'underwriter', 'claims_officer'] : ['director', 'accountant', 'loan_officer', 'cashier'];

        return Role::whereNull('institution_id')->whereIn('code', $codes)->pluck('name', 'code')->all() + array_combine($codes, array_map(Str::headline(...), $codes))
            + Role::where('institution_id', $institution->id)->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn (Role $role) => ['own:'.$role->id => $role->name])->all();
    }

    /**
     * @param  array<string, list<?string>>  $rules
     *
     * @throws \DomainException when there are not enough people for it.
     */
    public function setRules(Institution $institution, array $rules, User $by): void
    {
        $old = self::rules($institution->id);
        foreach ($rules as $kind => $roles) {
            if ($missing = $this->missing($institution, $kind, $roles)) {
                throw new \DomainException(config('signings')[$kind]['label'].': '.$missing);
            }
        }
        DB::transaction(function () use ($institution, $rules, $old, $by): void {
            InstitutionSetting::setValue($institution->id, self::SETTING, (string) json_encode((object) $rules));
            // A round that began under other rules does not go on under these.
            $changed = array_filter(array_keys(config('signings')), fn (string $kind) => ($old[$kind] ?? null) !== ($rules[$kind] ?? null));
            Signing::where('institution_id', $institution->id)->where('status', Signing::OPEN)->whereIn('kind', array_diff($changed, ['approval']))->get()
                ->each(fn (Signing $signing) => $this->cancel($signing, 'The steps were changed', $by));
            AuditLog::record('UPDATE', $institution, null, 'Signed in the system: '.($rules === [] ? 'nothing' : implode(', ', array_map(fn (string $kind) => config('signings')[$kind]['label'], array_keys($rules)))));
        });
    }

    /**
     * Whether everybody who is needed is there, each a different person.
     *
     * @param  list<?string>  $roles
     */
    public function missing(Institution $institution, string $kind, array $roles): ?string
    {
        $staff = User::where('institution_id', $institution->id)->where('is_active', true)->with('roles')->get()->reject->isSuperAdmin();
        $names = self::roles($institution);
        $seats = [];
        foreach (config('signings')[$kind]['steps'] as $at => [$title]) {
            $role = $roles[$at] ?? null;
            $seats[$title.($role ? ' ('.($names[$role] ?? $role).')' : '')] = $staff->filter(fn (User $user) => $kind === 'approval' ? $at === 0 || Gate::forUser($user)->allows('approvals.decide') : $this->holds($user, $role))->pluck('id')->all();
        }
        if ($last = config('signings')[$kind]['last'] ?? null) {
            $seats['who pays it out'] = $staff->filter(fn (User $user) => Gate::forUser($user)->allows($last))->pluck('id')->all();
        }

        // Give every seat its own person, moving others over where that helps.
        $taken = [];
        $seat = function (string $name, array &$tried) use (&$seat, &$taken, $seats): bool {
            foreach ($seats[$name] as $person) {
                if (isset($tried[$person])) {
                    continue;
                }
                $tried[$person] = true;
                if (! isset($taken[$person]) || $seat($taken[$person], $tried)) {
                    $taken[$person] = $name;

                    return true;
                }
            }

            return false;
        };
        foreach (array_keys($seats) as $name) {
            $tried = [];
            if (! $seat($name, $tried)) {
                return count($seats).' different people are needed, and nobody is left for: '.$name.'. Add a user first.';
            }
        }

        return null;
    }

    public function holds(User $user, ?string $role): bool
    {
        return $role !== null && (str_starts_with($role, 'own:')
            ? $user->roles->contains(fn (Role $one) => 'own:'.$one->id === $role && $one->institution_id === $user->institution_id && $one->is_active)
            : in_array($role, $user->roleCodes(), true));
    }

    // ---- Where a paper stands

    /** The round that counts: the one going on, or the finished one. */
    public function current(string $kind, Model $subject, string $ref = ''): ?Signing
    {
        return $this->rounds($kind, $subject, $ref)->where('status', '!=', Signing::VOID)->latest('id')->with('signatures')->first();
    }

    /** A finished round whose figures are still those of the paper. Only then does a paper carry the signatures. */
    public function finished(string $kind, Model $subject, string $ref = ''): ?Signing
    {
        $signing = $this->rounds($kind, $subject, $ref)->where('status', Signing::COMPLETE)->latest('id')->with('signatures', 'institution')->first();

        return $signing && $this->stands($signing, $subject) ? $signing : null;
    }

    /** Untouched, and the paper still says the same. */
    public function stands(Signing $signing, ?Model $subject = null): bool
    {
        $subject ??= $signing->signable()->withoutGlobalScopes()->first();

        return $subject !== null && $signing->isUntouched() && $signing->content === $this->content($signing->kind, $subject, $signing->ref, $signing);
    }

    /** @return Collection<int, Signing> The finished rounds of a paper that is signed in more than one go, such as the salaries of a month. */
    public function papers(string $kind, Model $subject, string $ref = ''): Collection
    {
        return $this->rounds($kind, $subject, $ref)->where('status', Signing::COMPLETE)->with('signatures')->latest('id')->get();
    }

    public function ofSalary(PayrollSalary $salary): ?Signing
    {
        $institution = $salary->employee?->institution_id ? Institution::find($salary->employee->institution_id) : null;
        $signing = $institution ? $this->papers('payroll', $institution, $salary->payroll_month)->first(fn (Signing $one) => in_array($salary->id, array_column($one->said(), 'id'), true)) : null;

        return $signing && $this->stands($signing, $institution) ? $signing->loadMissing('institution') : null;
    }

    /**
     * Everything the page of a paper shows about its signatures, or null when it is not signed here.
     *
     * @return ?array<string, mixed>
     */
    public function state(string $kind, Model $subject, User $user, string $ref = ''): ?array
    {
        $institutionId = $this->institutionId($subject);
        $isOn = $this->isOn($kind, $institutionId);
        $signing = $this->current($kind, $subject, $ref);
        if (! $isOn && ! $signing?->isComplete()) {
            return null;
        }
        // Salaries added after a month was signed start a round of their own.
        if ($kind === 'payroll' && $signing?->isComplete() && $isOn && $this->canStart($kind, $subject, $ref)) {
            $signing = null;
        }
        $content = $this->content($kind, $subject, $ref, $signing);
        $isStale = $signing !== null && $signing->content !== $content;
        if ($signing === null && ! $this->canStart($kind, $subject, $ref)) {
            return null;
        }
        $isDone = $signing?->isComplete() ?? false;
        $signatures = $isStale && ! $isDone ? collect() : ($signing?->signatures ?? collect());
        $plan = $signing && ! ($isStale && ! $isDone) ? $signing->plan() : $this->plan($kind, $institutionId);
        $next = $isDone ? null : $signatures->count();
        $people = $next === null ? collect() : $this->able($institutionId, $plan[$next][1], $signatures->pluck('user_id')->all());
        $roles = self::roles(Institution::findOrFail($institutionId));

        return [
            'kind' => $kind, 'id' => $subject->getKey(), 'ref' => $ref, 'signing' => $signing, 'isDone' => $isDone, 'isStale' => $isStale, 'isUntouched' => $signing?->isUntouched() ?? true,
            'steps' => array_map(fn (array $step, int $at) => ['title' => $step[0], 'role' => $roles[$step[1]] ?? '', 'signature' => $signatures->firstWhere('step', $at + 1)], $plan, array_keys($plan)),
            'next' => $next, 'waitsFor' => $people->pluck('name')->all(), 'mine' => $people->contains('id', $user->id), 'isLast' => $next !== null && $next === count($plan) - 1,
            'mayReturn' => ($people->contains('id', $user->id) || $signatures->contains('user_id', $user->id)) && $signatures->isNotEmpty() && $this->canReturn($kind, $subject, $isDone),
            'seen' => hash('sha256', $content),
            'before' => $this->rounds($kind, $subject, $ref)->where('status', Signing::VOID)->has('signatures')->with('signatures', 'voider')->latest('id')->limit(5)->get(),
        ];
    }

    /**
     * What this person can sign now.
     *
     * @return Collection<int, array{title: string, body: string, url: string, kind: string}>
     */
    public function waitingFor(User $user): Collection
    {
        $institution = Tenant::institution();
        if (! $institution || $user->institution_id !== $institution->id) {
            return collect();
        }
        $mine = array_filter(array_intersect_key(self::rules($institution->id), self::kindsFor($institution)), fn (array $roles) => array_filter($roles, fn (?string $role) => $this->holds($user, $role)) !== []);
        $papers = collect();
        if (isset($mine['loan'])) {
            Loan::where('status', 'Pending')->with('client', 'coBorrowers')->oldest('id')->get()->each(fn (Loan $loan) => $papers->push(['loan', $loan, '', $loan->loan_no, $loan->client?->full_name.', TZS '.number_format((float) ($loan->approved_amount ?? $loan->applied_amount)), route('loans.show', $loan, false)]));
        }
        if (isset($mine['payroll']) && $user->can('payroll.manage')) {
            PayrollSalary::where('status', 'Draft')->selectRaw('payroll_month, count(*) as people, sum(net_pay) as net')->groupBy('payroll_month')->get()
                ->each(fn ($month) => $papers->push(['payroll', $institution, $month->payroll_month, 'Salaries of '.$month->payroll_month, $month->people.' people, TZS '.number_format((float) $month->net).' net', route('payroll.index', ['month' => $month->payroll_month], false)]));
        }
        if (isset($mine['bot']) && $user->can('compliance.manage')) {
            // A quarter that nobody signed yet may still be in the making.
            BotMsp2Return::where('institution_id', $institution->id)->where('status', 'draft')->whereIn('id', Signing::where('kind', 'bot')->where('status', Signing::OPEN)->select('signable_id'))->get()
                ->each(fn (BotMsp2Return $return) => $papers->push(['bot', $return, '', 'BOT return '.$return->quarterLabel(), 'Bank of Tanzania', route('compliance.bot.index', ['year' => $return->year, 'quarter' => $return->quarter], false)]));
        }
        $rounds = Signing::where('status', Signing::OPEN)->with('signatures')->get()->keyBy(fn (Signing $one) => $one->kind.'|'.$one->signable_id.'|'.$one->ref);

        return $papers->filter(function (array $paper) use ($rounds, $mine, $user): bool {
            [$kind, $subject, $ref] = $paper;
            $round = $rounds->get($kind.'|'.$subject->getKey().'|'.$ref);
            $signed = $round && $round->content === $this->content($kind, $subject, $ref, $round) ? $round->signatures : collect();

            return ! $signed->contains('user_id', $user->id) && $this->holds($user, $mine[$kind][$signed->count()] ?? null);
        })->map(fn (array $paper) => ['title' => $paper[3], 'body' => $paper[4], 'url' => $paper[5], 'kind' => $paper[0]])->values();
    }

    // ---- Signing

    /**
     * @param  string  $seen  Fingerprint of what the signer had before their eyes.
     * @return bool Whether this was the last signature.
     *
     * @throws \DomainException
     */
    public function sign(string $kind, Model $subject, string $ref, User $user, string $seen, ?string $note = null): bool
    {
        $signing = DB::transaction(function () use ($kind, $subject, $ref, $user, $seen, $note): Signing {
            $subject = $this->lock($subject);
            $institutionId = $this->institutionId($subject);
            if (! $this->isOn($kind, $institutionId)) {
                throw new \DomainException('This is not signed in the system.');
            }
            if (! $this->canStart($kind, $subject, $ref)) {
                throw new \DomainException('This was decided already.');
            }
            $content = $this->content($kind, $subject, $ref);
            if (! hash_equals(hash('sha256', $content), $seen)) {
                throw new \DomainException('This was changed after you opened it. Read it again, then sign.');
            }
            $signing = $this->rounds($kind, $subject, $ref)->where('status', Signing::OPEN)->latest('id')->first();
            if ($signing && $signing->content !== $content) {
                $this->cancel($signing, 'It was changed after it was signed');
                $signing = null;
            }
            $signing ??= $this->begin($kind, $subject, $ref, $content);
            $step = $signing->signatures()->count();
            if ($signing->signatures->contains('user_id', $user->id)) {
                throw new \DomainException('You signed this already. Somebody else signs the next step.');
            }
            [$title, $role] = $signing->plan()[$step];
            if (! $this->holds($user, $role)) {
                throw new \DomainException("This step, {$title}, is signed by: ".(self::roles($signing->institution)[$role] ?? $role).'.');
            }
            $this->put($signing, $user, $note);
            if ($signing->isComplete()) {
                $this->carryOut($signing, $subject, $user, $note);
            }

            return $signing;
        });
        if ($signing->isComplete()) {
            if ($kind === 'loan') {
                app(Alerts::class)->loanApproved($subject->refresh());
                app(LoanOffers::class)->invite($subject);
            }
        } else {
            $this->tellNext($signing, $subject);
        }

        return $signing->isComplete();
    }

    /** Somebody who signs, or signed, sends it back: all signatures so far no longer count. */
    public function sendBack(string $kind, Model $subject, string $ref, User $user, string $reason): void
    {
        $told = DB::transaction(function () use ($kind, $subject, $ref, $user, $reason): array {
            $subject = $this->lock($subject);
            $state = $this->state($kind, $subject, $user, $ref);
            if (! ($state['mayReturn'] ?? false)) {
                throw new \DomainException('This cannot be sent back by you now.');
            }
            $signing = $state['signing'];
            $this->cancel($signing, $reason, $user);
            if ($kind === 'loan' && $subject->status === 'Approved') {
                $subject->update(['status' => 'Pending', 'approval_date' => null, 'approved_by' => null, 'approval_note' => null]);
            }

            return [...$signing->signatures->pluck('user_id')->all(), $subject->getAttribute('created_by')];
        });
        app(Alerts::class)->signingSentBack($told, $this->name($kind, $subject, $ref), $reason, $this->address($kind, $subject, $ref));
    }

    /** After a change: signatures under other words no longer count. */
    public function refresh(string $kind, Model $subject, string $ref = ''): void
    {
        $signing = $this->rounds($kind, $subject, $ref)->where('status', Signing::OPEN)->latest('id')->first();
        if ($signing && $signing->content !== $this->content($kind, $subject->fresh() ?? $subject, $ref)) {
            $this->cancel($signing, 'It was changed after it was signed');
        }
    }

    public function void(string $kind, Model $subject, string $reason, ?User $by = null, string $ref = ''): void
    {
        $this->rounds($kind, $subject, $ref)->where('status', '!=', Signing::VOID)->get()->each(fn (Signing $signing) => $this->cancel($signing, $reason, $by));
    }

    // ---- Work that needs a second person

    /** The one who asks. */
    public function ask(ApprovalRequest $held, User $maker): void
    {
        if ($this->isOn('approval', $held->institution_id)) {
            $held->refresh();
            $this->put($this->begin('approval', $held, '', $this->content('approval', $held)), $maker);
        }
    }

    /** The one who agrees. What was asked before signing was switched on is agreed to as before. */
    public function answer(ApprovalRequest $held, User $checker): void
    {
        $signing = $this->current('approval', $held);
        if ($signing === null || $signing->isComplete()) {
            return;
        }
        if (! $this->stands($signing, $held)) {
            throw new \DomainException('This was changed after it was asked for. Refuse it and do it again.');
        }
        $this->put($signing, $checker);
    }

    // ---- Gates of a loan

    public function ensureMayApprove(Loan $loan): void
    {
        if ($this->isOn('loan', $loan->institution_id) && ! ($loan->exists && $this->rounds('loan', $loan)->where('status', Signing::COMPLETE)->exists())) {
            throw new \DomainException('This loan is approved when everybody has signed it.');
        }
    }

    /** A loan approved before signing was switched on has no round, and is paid out as before. */
    public function ensureMayPay(Loan $loan, int $userId): void
    {
        $signing = $this->current('loan', $loan);
        if ($signing === null || ! $this->isOn('loan', $loan->institution_id)) {
            return;
        }
        if (! $signing->isComplete() || ! $this->stands($signing, $loan)) {
            throw new \DomainException('The loan is no longer what was signed. Send it back and have it signed again.');
        }
        $this->ensureNotSigner($loan, $userId);
    }

    public function ensureNotSigner(Loan $loan, int $userId): void
    {
        if ($this->isOn('loan', $loan->institution_id) && $this->current('loan', $loan)?->signatures->contains('user_id', $userId)) {
            throw new \DomainException('You signed this loan. Somebody else pays it out.');
        }
    }

    // ---- Inside

    private function rounds(string $kind, Model $subject, string $ref = ''): mixed
    {
        return Signing::where('kind', $kind)->where('signable_type', $subject->getMorphClass())->where('signable_id', $subject->getKey())->where('ref', $ref);
    }

    private function lock(Model $subject): Model
    {
        return $subject->newQuery()->whereKey($subject->getKey())->lockForUpdate()->firstOrFail();
    }

    private function institutionId(Model $subject): int
    {
        return (int) ($subject instanceof Institution ? $subject->id : $subject->getAttribute('institution_id'));
    }

    /** @return list<array{0: string, 1: ?string}> */
    private function plan(string $kind, int $institutionId): array
    {
        $roles = self::rules($institutionId)[$kind] ?? [];

        return array_map(fn (array $step, int $at) => [$step[0], $roles[$at] ?? $step[1]], config('signings')[$kind]['steps'], array_keys(config('signings')[$kind]['steps']));
    }

    /** @return Collection<int, User> */
    private function able(int $institutionId, ?string $role, array $signed): Collection
    {
        return User::where('institution_id', $institutionId)->where('is_active', true)->whereNotIn('id', array_filter($signed))->with('roles')->orderBy('name')->get()
            ->filter(fn (User $user) => ! $user->isSuperAdmin() && $this->holds($user, $role))->values();
    }

    private function canStart(string $kind, Model $subject, string $ref): bool
    {
        return match ($kind) {
            'loan' => $subject->status === 'Pending',
            'payroll' => $this->drafts($ref)->exists(),
            'bot' => ! $subject->isSubmitted(),
            default => $subject->status === ApprovalRequest::WAITING,
        };
    }

    private function canReturn(string $kind, Model $subject, bool $isDone): bool
    {
        return ! $isDone || ($kind === 'loan' && $subject->status === 'Approved' && $this->isOn('loan', $subject->institution_id));
    }

    private function drafts(string $month): mixed
    {
        return PayrollSalary::where('payroll_month', $month)->where('status', 'Draft');
    }

    /** The words and figures a signature stands for, always written the same way. */
    private function content(string $kind, Model $subject, string $ref = '', ?Signing $signing = null): string
    {
        $money = fn (mixed $amount): string => number_format((float) $amount, 2, '.', '');
        $content = match ($kind) {
            'loan' => [
                'loan' => $subject->loan_no, 'client' => $subject->client_id, 'product' => $subject->product_id, 'amount' => $subject->isForeign() ? $subject->say($subject->approved_amount ?? $subject->applied_amount, $subject->rateAtPayout()) : $money($subject->approved_amount ?? $subject->applied_amount),
                'tenor' => (int) $subject->tenor, 'unit' => $subject->tenor_unit, 'rate' => number_format((float) $subject->interest_rate, 4, '.', ''), 'rate_every' => $subject->rate_frequency, 'method' => $subject->interest_method,
                'grace' => [(int) $subject->grace_period_principal, (int) $subject->grace_period_interest], 'fees' => array_map(fn (mixed $fee): string => $subject->isForeign() ? number_format((float) $fee / max(1, (float) ($subject->approved_amount ?? $subject->applied_amount)) * 100, 2).'%' : $money($fee), [$subject->processing_fee, $subject->insurance_fee, $subject->other_fees]),
                'guarantors' => array_values(array_filter([$subject->guarantor1_id, $subject->guarantor2_id])), 'co_borrowers' => $subject->coBorrowers()->withoutGlobalScopes()->pluck('clients.id')->sort()->values()->all(),
                'clears' => $subject->refinances_loan_id,
                // Only on loans of goods, so that signatures given before stay as they were.
                ...($subject->givesGoods() ? ['seller' => $subject->vendor_id, 'goods' => $subject->goods()->orderBy('id')->get()->map(fn (LoanGood $good) => [$good->description, $good->quantity, $money($good->unit_price)])->all()] : []),
            ],
            'payroll' => ($signing?->isComplete() ? PayrollSalary::whereIn('id', array_column($signing->said(), 'id')) : $this->drafts($ref))->orderBy('id')->get()
                ->map(fn (PayrollSalary $salary) => ['id' => $salary->id, 'employee' => $salary->employee_id, 'gross' => $money($salary->gross_pay), 'deductions' => $money($salary->total_deductions), 'net' => $money($salary->net_pay)])->all(),
            'bot' => $subject->entries()->orderBy('report')->orderBy('id')->get()->map(fn ($entry) => [$entry->report, $entry->reference_type, $entry->reference_id, $entry->data])->all(),
            default => ['action' => $subject->action, 'path' => $subject->path, 'subject' => $subject->subject, 'amount' => $subject->amount === null ? null : $money($subject->amount), 'input' => $subject->input, 'by' => $subject->made_by],
        };

        return (string) json_encode($this->sorted($content), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** The database gives the names of a JSON column back in an order of its own. */
    private function sorted(array $values): array
    {
        if (! array_is_list($values)) {
            ksort($values);
        }

        return array_map(fn (mixed $value) => is_array($value) ? $this->sorted($value) : $value, $values);
    }

    private function begin(string $kind, Model $subject, string $ref, string $content): Signing
    {
        $institutionId = $this->institutionId($subject);

        return Signing::create([
            'institution_id' => $institutionId, 'kind' => $kind, 'signable_type' => $subject->getMorphClass(), 'signable_id' => $subject->getKey(), 'ref' => $ref,
            'steps' => (string) json_encode($this->plan($kind, $institutionId)), 'content' => $content,
        ]);
    }

    private function put(Signing $signing, User $user, ?string $note = null): void
    {
        $this->ensureCanSign($user, $signing->institution_id);
        $signing->load('signatures');
        if (! $signing->isUntouched()) {
            throw new \DomainException('An earlier signature is not as it was made. Send this back and start again.');
        }
        $signature = new Signature([
            'signing_id' => $signing->id, 'step' => $signing->signatures->count() + 1, 'user_id' => $user->id, 'name' => $user->name, 'title' => $user->signature_title ?: ($user->roles->first()?->name ?? $user->account_type),
            'signature_path' => $user->signature_path, 'note' => $note, 'signed_at' => now()->startOfSecond(),
        ]);
        $signature->seal = $signature->fingerprint($signing);
        $signature->save();
        $signing->load('signatures');
        AuditLog::record('SIGN', $signing, $signing->ref ?: null, config('signings')[$signing->kind]['label'].': '.$signing->plan()[$signature->step - 1][0].' '.$user->name);

        if ($signing->signatures->count() === count($signing->plan())) {
            $now = now()->startOfSecond();
            $signing->fill(['status' => Signing::COMPLETE, 'completed_at' => $now, 'check_code' => Str::upper(Str::random(16)), 'stamp_path' => app(Stamp::class)->path($signing->institution, $now)]);
            $signing->fill(['seal' => $signing->fingerprint()])->save();
        }
    }

    public function ensureCanSign(User $user, int $institutionId): void
    {
        if ($user->institution_id !== $institutionId || $user->isSuperAdmin()) {
            throw new \DomainException('Only the staff of the institution sign its papers.');
        }
        if (blank($user->signature_path)) {
            throw new \DomainException('Put your signature in first, under My signature on the page Approvals.');
        }
    }

    private function carryOut(Signing $signing, Model $subject, User $user, ?string $note): void
    {
        match ($signing->kind) {
            'loan' => app(LoanDecisions::class)->approve($subject, $user, null, $note),
            'payroll' => $this->drafts($signing->ref)->with('employee')->lockForUpdate()->get()->each(fn (PayrollSalary $salary) => app(Payroll::class)->approve($salary, $user->id)),
            'bot' => $subject->update(['status' => 'submitted', 'submitted_by' => $user->id, 'submitted_at' => Carbon::now()]),
        };
        // The work itself must not have changed what was signed.
        if (! $this->stands($signing, $subject->fresh())) {
            throw new \DomainException('This was changed while it was being signed. Open it again.');
        }
    }

    private function cancel(Signing $signing, string $reason, ?User $by = null): void
    {
        $signing->update(['status' => Signing::VOID, 'void_reason' => Str::limit($reason, 250), 'voided_by' => $by?->id, 'voided_at' => now()]);
        if ($signing->signatures()->exists()) {
            AuditLog::record('VOID', $signing, $signing->ref ?: null, config('signings')[$signing->kind]['label'].': signatures no longer count. '.$reason);
        }
    }

    private function tellNext(Signing $signing, Model $subject): void
    {
        [$title, $role] = $signing->plan()[$signing->signatures->count()];
        app(Alerts::class)->signatureWaits($this->able($signing->institution_id, $role, $signing->signatures->pluck('user_id')->all()), $this->name($signing->kind, $subject, $signing->ref), $title, $this->address($signing->kind, $subject, $signing->ref));
    }

    /** @return Collection<int, User> Who signs a new application first. */
    public function first(Loan $loan): Collection
    {
        return $this->able($loan->institution_id, $this->plan('loan', $loan->institution_id)[0][1], []);
    }

    public function name(string $kind, Model $subject, string $ref): string
    {
        return match ($kind) {
            'loan' => 'Loan '.$subject->loan_no.', '.$subject->client?->full_name, 'payroll' => 'Salaries of '.$ref, 'bot' => 'BOT return '.$subject->quarterLabel(), default => $subject->describe()
        };
    }

    private function address(string $kind, Model $subject, string $ref): string
    {
        return match ($kind) {
            'loan' => route('loans.show', $subject, false), 'payroll' => route('payroll.index', ['month' => $ref], false),
            'bot' => route('compliance.bot.index', ['year' => $subject->year, 'quarter' => $subject->quarter], false), default => route('approvals.index', ['open' => $subject->getKey()], false),
        };
    }
}
