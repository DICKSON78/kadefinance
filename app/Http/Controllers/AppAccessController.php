<?php

namespace App\Http\Controllers;

use App\Models\AppRule;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Support\Abilities;
use App\Support\AppAccess;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** A director chooses who sees which app, and who installs them. */
class AppAccessController extends Controller
{
    public function __construct(private readonly AppAccess $access) {}

    public function index(Request $request): View
    {
        $id = Tenant::require();
        $show = in_array($request->query('show'), ['people', 'install'], true) ? $request->query('show') : 'roles';
        $apps = AppAccess::choosable(Tenant::institution());
        $staff = User::with('roles')->where('institution_id', $id)->where('is_active', true)->get();
        $rules = AppRule::query()->where('institution_id', $id)->get();
        $installers = $staff->filter(fn (User $one): bool => $one->can('apps.manage'));

        return view('users.access', [
            'show' => $show, 'apps' => $apps, 'roles' => $show === 'people' ? collect() : $this->roles()->map(fn (Role $role): array => $this->row($role, $show === 'install' ? [AppAccess::STORE] : array_keys($apps), $request->user())),
            'people' => $show === 'roles' ? null : User::with(['roles', 'branch'])->where('institution_id', $id)->where('is_active', true)->when($show === 'install', fn ($query) => $query->whereKey($installers->modelKeys()))->orderBy('name')->listing(),
            'sees' => fn (User $user): array => array_filter($apps, fn (string $key): bool => $this->access->shows($user, $key), ARRAY_FILTER_USE_KEY),
            'own' => $rules->whereNotNull('user_id')->countBy('user_id'),
            'cards' => [
                ['ph-squares-four', 'Apps', number_format(count($apps)), 'Installed here'],
                ['ph-users', 'People', number_format($staff->count()), 'Who can sign in'],
                ['ph-sliders-horizontal', 'Own choices', number_format($rules->count()), number_format($rules->whereNotNull('user_id')->count()).' for one person'],
                ['ph-storefront', 'Install apps', number_format($installers->count()), Str::limit($installers->pluck('name')->implode(', ') ?: 'Nobody', 40)],
            ],
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $institution = Tenant::institution() ?? abort(404);
        $keys = [...array_keys(AppAccess::choosable($institution)), AppAccess::STORE];
        $data = $request->validate([
            'apps' => ['required', 'array'], 'apps.*' => [Rule::in($keys)], 'roles' => ['required', 'array'], 'roles.*' => ['integer', Rule::in($this->roles()->pluck('id'))], 'sees' => ['nullable', 'array'], 'sees.*' => ['array'],
        ]);
        $changes = [];
        DB::transaction(function () use ($data, $request, $institution, &$changes): void {
            foreach ($this->roles()->whereIn('id', $data['roles']) as $role) {
                if (! $this->maySetRole($request->user(), $role)) {
                    continue;
                }
                $sample = AppAccess::sample($role, $institution->id);
                foreach ($data['apps'] as $app) {
                    $wants = (bool) ($data['sees'][$role->id][$app] ?? false);
                    $usual = $this->access->usual($sample, $app);
                    if ($this->write($request->user(), $institution->id, $app, ['role_id' => $role->id], $wants === $usual ? null : $wants, $usual)) {
                        $changes[] = $role->name.($wants ? ' sees ' : ' does not see ').$this->name($app);
                    }
                }
            }
        });
        if ($changes === []) {
            return back()->with('success', 'Nothing was different.');
        }
        AuditLog::record('UPDATE', $institution, 'Apps', 'Changed who sees what: '.Str::limit(implode('; ', $changes), 900));

        return back()->with('success', count($changes).' '.Str::plural('change', count($changes)).' saved. They count at once.');
    }

    public function person(Request $request, User $user): View
    {
        $this->ensureHere($user);
        $apps = AppAccess::choosable(Tenant::institution());
        $chosen = AppRule::query()->where('institution_id', $user->institution_id)->where('user_id', $user->id)->pluck('allowed', 'app_key');
        $mine = Abilities::of($request->user());
        $rows = collect([...array_keys($apps), AppAccess::STORE])->map(fn (string $key): array => [
            'key' => $key, 'app' => $apps[$key] ?? null, 'name' => $this->name($key), 'choice' => $chosen[$key] ?? null, 'role' => $this->ofRole($user, $key), 'can' => $this->mayGive($mine, $key), 'gives' => $this->gives($key),
        ]);

        return view('users.access_person', ['person' => $user->load('roles', 'branch'), 'rows' => $rows, 'isFixed' => ! $this->maySetPerson($request->user(), $user)]);
    }

    public function savePerson(Request $request, User $user): RedirectResponse
    {
        $this->ensureHere($user);
        if (! $this->maySetPerson($request->user(), $user)) {
            throw new \DomainException('What '.$user->name.' sees is not changed here.');
        }
        $keys = [...array_keys(AppAccess::choosable(Tenant::institution())), AppAccess::STORE];
        $data = $request->validate(['choice' => ['required', 'array'], 'choice.*' => ['required', 'in:role,yes,no']]);
        $changes = [];
        DB::transaction(function () use ($data, $keys, $user, $request, &$changes): void {
            foreach (array_intersect_key($data['choice'], array_flip($keys)) as $app => $choice) {
                $allowed = ['role' => null, 'yes' => true, 'no' => false][$choice];
                if ($this->write($request->user(), $user->institution_id, $app, ['user_id' => $user->id], $allowed, $this->ofRole($user, $app))) {
                    $changes[] = $this->name($app).': '.['role' => 'as the role', 'yes' => 'always', 'no' => 'never'][$choice];
                }
            }
        });
        if ($changes !== []) {
            AuditLog::record('UPDATE', $user, $user->username ?? $user->email, 'Apps of '.$user->name.'. '.Str::limit(implode('; ', $changes), 900));
        }

        return redirect()->route('users.access', ['show' => 'people'])->with('success', $changes === [] ? 'Nothing was different.' : 'Saved for '.$user->name.'.');
    }

    /**
     * Keeps a choice, or takes it away when the role decides again. Returns whether something changed.
     *
     * @param  array{role_id: int}|array{user_id: int}  $for
     */
    private function write(User $by, int $institutionId, string $app, array $for, ?bool $allowed, bool $usual): bool
    {
        $rule = AppRule::query()->where('institution_id', $institutionId)->where('app_key', $app)->where($for)->first();
        if ($rule?->allowed === $allowed) {
            return false;
        }
        if ($allowed && ! $usual && ! $this->mayGive(Abilities::of($by), $app)) {
            throw new \DomainException('You can only give what you may open yourself: '.$this->name($app).'.');
        }
        $allowed === null ? $rule->delete() : AppRule::updateOrCreate(['institution_id' => $institutionId, 'app_key' => $app] + $for, ['allowed' => $allowed, 'set_by' => $by->id]);

        return true;
    }

    /** @return Collection<int, Role> */
    private function roles(): Collection
    {
        return Role::visibleTo(Tenant::currentId())->where('is_active', true)->whereNotIn('code', ['super_admin', ...Abilities::hiddenRoles(Tenant::institution())])
            ->withCount(['users' => fn ($users) => $users->where('institution_id', Tenant::currentId())->where('is_active', true)])->orderByRaw('institution_id is not null')->orderBy('id')->get();
    }

    /**
     * @param  list<string>  $keys
     * @return array{role: Role, isFixed: bool, cells: array<string, array{sees: bool, usual: bool, can: bool, gives: ?string}>}
     */
    private function row(Role $role, array $keys, User $by): array
    {
        $sample = AppAccess::sample($role, (int) Tenant::currentId());
        $mine = Abilities::of($by);
        $cells = [];
        foreach ($keys as $key) {
            $usual = $this->access->usual($sample, $key);
            $cells[$key] = ['sees' => $this->access->choice($sample, $key) ?? $usual, 'usual' => $usual, 'can' => $usual || $this->mayGive($mine, $key), 'gives' => $usual ? null : $this->gives($key)];
        }

        return ['role' => $role, 'isFixed' => ! $this->maySetRole($by, $role), 'cells' => $cells];
    }

    /** Whether their role shows it, leaving out what was chosen for this one person. */
    private function ofRole(User $user, string $app): bool
    {
        $sample = (new User(['account_type' => $user->account_type]))->forceFill(['institution_id' => $user->institution_id])->setRelation('roles', $user->roles);

        return $this->access->choice($sample, $app) ?? $this->access->usual($sample, $app);
    }

    /** @param  list<string>  $mine */
    private function mayGive(array $mine, string $app): bool
    {
        $ability = AppAccess::ability($app);

        return $ability !== null && in_array($ability, $mine, true);
    }

    /** What giving the app lets somebody do. */
    private function gives(string $app): ?string
    {
        $ability = AppAccess::ability($app);

        return $ability ? (array_merge(...array_values(Abilities::groups(Tenant::institution())))[$ability] ?? null) : null;
    }

    private function name(string $app): string
    {
        return $app === AppAccess::STORE ? 'Install and remove apps' : config("apps.{$app}.name");
    }

    /** Nobody changes what they see themselves. */
    private function maySetRole(User $by, Role $role): bool
    {
        return ! AppAccess::isFixedRole($role) && ! $by->roles->contains('id', $role->id);
    }

    private function maySetPerson(User $by, User $user): bool
    {
        return ! AppAccess::isFixed($user) && $by->id !== $user->id;
    }

    private function ensureHere(User $user): void
    {
        abort_unless(Tenant::require() === $user->institution_id, 404);
    }
}
