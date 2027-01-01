<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BillingInvoice;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\InstitutionType;
use App\Models\NotificationLog;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Alerts;
use App\Services\ListCards;
use App\Services\Mail\MailCheck;
use App\Services\SubscriptionService;
use App\Support\AppRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The console of the platform owner: institutions, what they pay, plans and apps. It counts how much
 * of its plan an institution uses, and never shows its clients, its loans or its money.
 */
class SaasController extends Controller
{
    private const MAIL = ['smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_from_address', 'smtp_from_name', 'imap_host', 'imap_port', 'imap_security', 'imap_username', 'imap_password', 'mail_asked'];

    public function dashboard(): View
    {
        $since = now()->startOfMonth()->subMonths(5);
        $running = Subscription::with('plan')->where('status', 'Active')->get();
        $trials = Subscription::with(['plan', 'institution'])->where('status', 'Trial')->whereBetween('trial_ends_at', [today(), today()->addDays(30)])->orderBy('trial_ends_at')->get();
        $due = BillingInvoice::whereIn('status', ['Pending', 'Overdue'])->get(['amount', 'due_date']);
        $all = Institution::with('region')->get(['id', 'name', 'mfi_tier', 'region_id', 'is_active']);

        return view('saas.dashboard', [
            'institutions' => $all->count(), 'active' => $all->where('is_active', true)->count(),
            'income' => (float) $running->sum('price_per_month'), 'running' => $running->count(),
            'trials' => $trials, 'due' => (float) $due->sum('amount'), 'late' => $due->filter(fn (BillingInvoice $one): bool => (bool) $one->due_date?->lt(today()))->count(), 'waiting' => $due->count(),
            'kinds' => $all->countBy(fn (Institution $one): string => InstitutionType::ABOUT[$one->mfi_tier][0] ?? 'Not said')->sortDesc(),
            'places' => $all->countBy(fn (Institution $one): string => $one->region?->name ?? 'Not said')->sortDesc()->take(6),
            'plans' => $running->countBy(fn (Subscription $one): string => $one->plan?->name ?? 'No plan')->sortDesc(),
            'signups' => $this->monthly(Institution::where('created_at', '>=', $since)->get(['created_at']), 'created_at'),
            'billed' => $this->monthly(BillingInvoice::where('status', 'Paid')->where('paid_at', '>=', $since)->get(['paid_at', 'amount']), 'paid_at', 'amount'),
            'newest' => Institution::with('currentSubscription.plan')->latest('id')->limit(6)->get(),
        ]);
    }

    /**
     * The last six months, this one included: a sum of one column, or a count of the rows.
     *
     * @return Collection<string, float|int>
     */
    private function monthly(Collection $rows, string $date, ?string $amount = null): Collection
    {
        $groups = $rows->groupBy(fn ($row) => $row->{$date}->format('Y-m'));

        return collect(range(5, 0))->mapWithKeys(function (int $ago) use ($groups, $amount): array {
            $month = now()->startOfMonth()->subMonths($ago);
            $found = $groups->get($month->format('Y-m'), collect());

            return [$month->format('M') => $amount ? (float) $found->sum($amount) : $found->count()];
        });
    }

    public function institutions(ListCards $cards): View
    {
        return view('saas.institutions', [
            'institutions' => Institution::with(['currentSubscription.plan', 'region'])->withCount('users')->orderBy('name')->listing(),
            'cards' => $cards->institutions(),
            'kinds' => InstitutionType::active()->orderBy('sort_order')->pluck('name'),
        ]);
    }

    public function institutionShow(Institution $institution, SubscriptionService $subscriptions): View
    {
        $used = $subscriptions->usage($institution);
        $settings = InstitutionSetting::where('institution_id', $institution->id)->whereIn('setting_key', self::MAIL)->pluck('setting_value', 'setting_key');
        $sent = NotificationLog::where('institution_id', $institution->id)->where('created_at', '>=', now()->subDays(30))->selectRaw('status, COUNT(*) as many')->groupBy('status')->pluck('many', 'status');

        return view('saas.institution_show', [
            'institution' => $institution,
            'subscription' => $institution->currentSubscription()->with('plan')->first(),
            'usage' => collect($used)->map(fn (int $many, string $limit): array => [$many, $institution->limit($limit)])->all(),
            'invoices' => BillingInvoice::where('institution_id', $institution->id)->latest('issued_at')->latest('id')->limit(12)->get(),
            // Whom we call. The other staff are the business of the institution.
            'directors' => User::where('institution_id', $institution->id)->where('is_active', true)->with('roles')->orderBy('id')->get()->filter(fn (User $user): bool => in_array('director', $user->roleCodes(), true))->values(),
            'apps' => collect(AppRegistry::forInstitutions())->filter(fn (array $app): bool => AppRegistry::suits($app, $institution))
                ->map(fn (array $app, string $key): array => $app + ['installed' => $institution->appInstalled($key), 'core' => AppRegistry::isCore($key), 'inPlan' => ($app['feature'] ?? null) === null || $institution->isFeatureEnabled($app['feature'])]),
            // A password never leaves the server; the page only says whether one is kept.
            'mail' => $settings->except(['smtp_password', 'imap_password'])->all(), 'kept' => $settings->only(['smtp_password', 'imap_password'])->filter()->keys()->all(),
            'asked' => json_decode((string) $settings->get('mail_asked'), true),
            'sent' => (int) $sent->sum(), 'failed' => (int) $sent->get('Failed', 0),
        ]);
    }

    /** The office asks us to connect its mail server; its own staff cannot point the system at one. */
    public function mailSave(Request $request, Institution $institution, Alerts $alerts): RedirectResponse
    {
        $data = $request->validate([
            'smtp_host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9.-]+$/'],
            'smtp_port' => ['nullable', 'integer', 'between:1,65535'],
            'smtp_username' => ['nullable', 'string', 'max:255'],
            'smtp_password' => ['nullable', 'string', 'max:255'],
            'smtp_from_address' => ['nullable', 'email'],
            'smtp_from_name' => ['nullable', 'string', 'max:100'],
            'imap_host' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.-]+$/'],
            'imap_port' => ['nullable', 'integer', 'between:1,65535'],
            'imap_security' => ['nullable', 'in:ssl,starttls'],
            'imap_username' => ['nullable', 'string', 'max:255'],
            'imap_password' => ['nullable', 'string', 'max:255'],
        ]);
        foreach ($data as $key => $value) {
            if (! str_ends_with($key, '_password') || filled($value)) {
                InstitutionSetting::setValue($institution->id, $key, $value);
            }
        }
        if (InstitutionSetting::getValue($institution->id, 'mail_asked')) {
            InstitutionSetting::setValue($institution->id, 'mail_asked', null);
            $alerts->mailConnected($institution->id);
        }
        AuditLog::record('UPDATE', $institution, $institution->code, 'Mail server connected by the platform');

        return back()->with('success', 'The mail server of '.$institution->name.' is saved.');
    }

    public function mailCheck(Institution $institution, MailCheck $check): RedirectResponse
    {
        return $check->answer($institution->id);
    }

    /** What institutions pay us. What their own clients pay them is not here. */
    public function payments(Request $request, ListCards $cards): View
    {
        $show = in_array($request->query('show'), ['waiting', 'paid'], true) ? $request->query('show') : 'all';

        return view('saas.payments', [
            'show' => $show,
            'cards' => $cards->planInvoices(),
            'invoices' => BillingInvoice::with(['institution', 'subscription.plan'])
                ->when($show === 'waiting', fn (Builder $query) => $query->whereIn('status', ['Pending', 'Overdue']))
                ->when($show === 'paid', fn (Builder $query) => $query->where('status', 'Paid'))
                ->latest('issued_at')->latest('id')->listing(),
        ]);
    }

    /**
     * Plan catalogue management. Global plans have institution_id = null;
     * per-institution custom plans override a tenant's pricing.
     */
    public function plans(Request $request)
    {
        $query = Plan::withoutGlobalScopes()->with('institution:id,name');
        if ($request->filled('q')) {
            $query->where('name', 'like', "%{$request->q}%");
        }
        $plans = $query->withCount('subscriptions')->orderBy('monthly_price')->get();

        $institutions = Institution::withoutGlobalScopes()->orderBy('name')->get(['id', 'name']);

        $editPlan = null;
        if ($request->filled('edit')) {
            $editPlan = $plans->firstWhere('id', $request->integer('edit'));
        }

        return view('saas.plans', compact('plans', 'institutions', 'editPlan'));
    }

    public function planStore(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:40'],
            'monthly_price' => ['required', 'numeric', 'min:0'],
            'annual_discount_pct' => ['nullable', 'numeric', 'between:0,100'],
            'institution_id' => ['nullable', 'exists:institutions,id'],
        ]);

        $plan = Plan::create([
            'institution_id' => $request->filled('institution_id') ? $request->institution_id : null,
            'name' => $request->name,
            'code' => $request->code,
            'monthly_price' => $request->monthly_price,
            'annual_discount_pct' => $request->annual_discount_pct ?? 0,
            'features' => $this->featuresFromRequest($request),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('saas.plans')->with('success', "Plan '{$plan->name}' created.");
    }

    public function planUpdate(Request $request, Plan $plan)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:40'],
            'monthly_price' => ['required', 'numeric', 'min:0'],
            'annual_discount_pct' => ['nullable', 'numeric', 'between:0,100'],
            'institution_id' => ['nullable', 'exists:institutions,id'],
        ]);

        $plan->update([
            'institution_id' => $request->filled('institution_id') ? $request->institution_id : null,
            'name' => $request->name,
            'code' => $request->code,
            'monthly_price' => $request->monthly_price,
            'annual_discount_pct' => $request->annual_discount_pct ?? 0,
            'features' => $this->featuresFromRequest($request),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('saas.plans')->with('success', "Plan '{$plan->name}' updated.");
    }

    public function planToggle(Plan $plan)
    {
        $plan->update(['is_active' => ! $plan->is_active]);

        return back()->with('success', "Plan '{$plan->name}' ".($plan->is_active ? 'activated' : 'deactivated').'.');
    }

    private function featuresFromRequest(Request $request): array
    {
        $features = [];

        foreach (array_keys(Plan::LIMITS) as $limit) {
            $features[$limit] = max(0, $request->integer("limit_{$limit}"));
        }
        foreach (array_keys(Plan::featureLabels()) as $feature) {
            $features[$feature] = $request->boolean("feature_{$feature}");
        }

        return $features;
    }

    /** App catalogue: install/uninstall any mini-app per institution platform-wide. */
    public function apps()
    {
        $catalogue = collect(AppRegistry::forInstitutions());
        $institutions = Institution::withoutGlobalScopes()->orderBy('name')->get(['id', 'name']);
        $installed = Institution::withoutGlobalScopes()->with('currentSubscription.plan', 'apps')->orderBy('name')->get()
            ->flatMap(fn (Institution $institution) => $catalogue->keys()->filter(fn ($key) => $institution->appInstalled($key))
                ->map(fn ($key) => ['app' => $key, 'institution' => $institution->name]))
            ->groupBy('app')->map->pluck('institution');

        return view('saas.apps', compact('catalogue', 'institutions', 'installed'));
    }

    public function appToggle(Request $request)
    {
        $request->validate([
            'institution_id' => ['required', 'exists:institutions,id'],
            'app_key' => ['required', 'string'],
        ]);

        if (! isset(AppRegistry::forInstitutions()[$request->app_key]) || AppRegistry::isCore($request->app_key)) {
            return back()->with('error', '"'.$request->app_key.'" cannot be installed or removed.');
        }

        $install = $request->boolean('installed');
        $institution = Institution::withoutGlobalScopes()->findOrFail($request->institution_id);

        if (! AppRegistry::suits(config("apps.{$request->app_key}"), $institution)) {
            return back()->with('error', config("apps.{$request->app_key}.name")." is not for {$institution->name}'s kind of institution.");
        }

        $institution->toggleApp($request->app_key, $install);
        AuditLog::record($install ? 'INSTALL' : 'UNINSTALL', $institution, $request->app_key, config("apps.{$request->app_key}.name").($install ? ' installed' : ' removed').' by the platform');

        return back()->with(
            'success',
            "'".config("apps.{$request->app_key}.name")."' ".($install ? 'installed for' : 'removed from')." {$institution->name}."
        );
    }
}
