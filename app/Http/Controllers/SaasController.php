<?php

namespace App\Http\Controllers;

use App\Models\BillingInvoice;
use App\Models\ClickpesaTransaction;
use App\Models\Client;
use App\Models\Institution;
use App\Models\InstitutionApps;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\NotificationLog;
use App\Models\Plan;
use App\Models\RepaymentSchedule;
use App\Models\Subscription;
use App\Models\User;
use App\Services\ListCards;
use App\Support\AppRegistry;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * SaaS console for the platform owner. Reads across all tenant institutions,
 * so every query is explicitly unscoped (institution-scoped relations are
 * not used here).
 */
class SaasController extends Controller
{
    public function dashboard()
    {
        $institutions = Institution::count();
        $activeInstitutions = Institution::where('is_active', true)->count();
        $users = User::count();
        $clients = Client::withoutGlobalScopes()->count();
        $loans = Loan::withoutGlobalScopes()->count();
        $loansDisbursed = Loan::withoutGlobalScopes()->whereNotNull('disbursement_date')->sum('disbursed_amount');
        $collected = LoanRepayment::withoutGlobalScopes()->whereNull('reversed_at')->sum('amount');
        $outstanding = RepaymentSchedule::withoutGlobalScopes()->whereIn('status', ['Pending', 'Partially_Paid'])->sum('balance');

        $activeSubscriptions = Subscription::withoutGlobalScopes()->where('status', 'Active')->count();
        $mrr = Subscription::withoutGlobalScopes()->where('status', 'Active')->sum('price_per_month');
        $trialsEndingSoon = Subscription::withoutGlobalScopes()
            ->where('status', 'Trial')
            ->where('trial_ends_at', '<=', now()->addDays(30))
            ->where('trial_ends_at', '>=', now())
            ->count();
        $invoicesOutstanding = BillingInvoice::withoutGlobalScopes()->whereIn('status', ['Pending', 'Overdue'])->sum('amount');

        $mobilePayments = ClickpesaTransaction::withoutGlobalScopes()->count();
        $mobilePaymentsProcessing = ClickpesaTransaction::withoutGlobalScopes()->whereIn('status', ['Pending', 'Processing'])->count();
        $mobilePaymentsSuccess = ClickpesaTransaction::withoutGlobalScopes()->where('status', 'Success')->sum('amount');

        $since = now()->startOfMonth()->subMonths(5);
        $signups = $this->monthly(Institution::where('created_at', '>=', $since)->get(['created_at']), 'created_at');
        $billed = $this->monthly(BillingInvoice::withoutGlobalScopes()->where('status', 'Paid')->where('paid_at', '>=', $since)->get(['paid_at', 'amount']), 'paid_at', 'amount');

        $topInstitutions = Institution::withCount([])->get()
            ->map(function (Institution $institution) {
                $institution->client_count = Client::withoutGlobalScopes()->where('institution_id', $institution->id)->count();
                $institution->loan_count = Loan::withoutGlobalScopes()->where('institution_id', $institution->id)->count();
                $institution->user_count = User::where('institution_id', $institution->id)->count();

                return $institution;
            })
            ->filter(fn ($i) => $i->loan_count > 0)
            ->sortByDesc('loan_count')
            ->take(8)
            ->values();

        return view('saas.dashboard', compact(
            'institutions', 'activeInstitutions', 'users', 'clients', 'loans',
            'loansDisbursed', 'collected', 'outstanding',
            'activeSubscriptions', 'mrr', 'trialsEndingSoon', 'invoicesOutstanding',
            'mobilePayments', 'mobilePaymentsProcessing', 'mobilePaymentsSuccess',
            'topInstitutions', 'signups', 'billed',
        ));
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

    public function institutions(Request $request)
    {
        $query = Institution::query();

        if ($request->filled('q')) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$request->q}%")->orWhere('code', 'like', "%{$request->q}%"));
        }

        $institutions = $query->orderBy('name')->get()->map(function (Institution $institution) {
            $institution->client_count = Client::withoutGlobalScopes()->where('institution_id', $institution->id)->count();
            $institution->loan_count = Loan::withoutGlobalScopes()->where('institution_id', $institution->id)->count();
            $institution->user_count = User::where('institution_id', $institution->id)->count();
            $institution->subscription = $institution->currentSubscription()->with('plan')->first();

            return $institution;
        });

        return view('saas.institutions', compact('institutions') + ['cards' => app(ListCards::class)->institutions($institutions)]);
    }

    public function institutionShow(Request $request, Institution $institution)
    {
        $institution->user_count = User::where('institution_id', $institution->id)->count();
        $institution->client_count = Client::withoutGlobalScopes()->where('institution_id', $institution->id)->count();
        $institution->loan_count = Loan::withoutGlobalScopes()->where('institution_id', $institution->id)->count();
        $institution->outstanding = RepaymentSchedule::withoutGlobalScopes()->where('institution_id', $institution->id)->whereIn('status', ['Pending', 'Partially_Paid'])->sum('balance');

        $subscription = $institution->currentSubscription()->with('plan')->first();

        $subscriptions = Subscription::withoutGlobalScopes()
            ->with(['plan'])
            ->where('institution_id', $institution->id)
            ->orderByDesc('start_date')
            ->get();

        $invoices = BillingInvoice::withoutGlobalScopes()
            ->where('institution_id', $institution->id)
            ->orderByDesc('billing_period')
            ->get();

        $apps = InstitutionApps::withoutGlobalScopes()
            ->where('institution_id', $institution->id)
            ->get()
            ->keyBy('app_key');

        $gateway = InstitutionSetting::where('institution_id', $institution->id)
            ->pluck('setting_value', 'setting_key')
            ->all();

        $payments = ClickpesaTransaction::withoutGlobalScopes()
            ->where('clickpesa_transactions.institution_id', $institution->id)
            ->leftJoin('loans', 'loans.id', '=', 'clickpesa_transactions.loan_id')
            ->leftJoin('billing_invoices', 'billing_invoices.id', '=', 'clickpesa_transactions.billing_invoice_id')
            ->select('clickpesa_transactions.*', 'loans.loan_no as loan_no', 'billing_invoices.invoice_no as invoice_no')
            ->orderByDesc('clickpesa_transactions.id')
            ->limit(15)
            ->get();

        $notifications = NotificationLog::where('institution_id', $institution->id)
            ->latest('id')
            ->limit(10)
            ->get();

        return view('saas.institution_show', compact(
            'institution', 'subscription', 'subscriptions', 'invoices',
            'apps', 'gateway', 'payments', 'notifications',
        ));
    }

    public function gatewaySave(Request $request, Institution $institution)
    {
        $request->validate([
            'clickpesa_enabled' => ['nullable', 'in:on,1'],
            'clickpesa_client_id' => ['nullable', 'string', 'max:255'],
            'clickpesa_api_key' => ['nullable', 'string', 'max:255'],
            'clickpesa_webhook_secret' => ['nullable', 'string', 'max:255'],
        ]);

        InstitutionSetting::setValue($institution->id, 'clickpesa_enabled', $request->boolean('clickpesa_enabled') ? '1' : '0');
        InstitutionSetting::setValue($institution->id, 'clickpesa_client_id', trim((string) $request->clickpesa_client_id));
        if ($request->filled('clickpesa_api_key')) {
            InstitutionSetting::setValue($institution->id, 'clickpesa_api_key', trim($request->clickpesa_api_key));
        }
        if ($request->filled('clickpesa_webhook_secret')) {
            InstitutionSetting::setValue($institution->id, 'clickpesa_webhook_secret', trim($request->clickpesa_webhook_secret));
        }

        return back()->with('success', 'Mobile payment (Clickpesa) settings saved for '.$institution->name.'.');
    }

    public function payments(Request $request)
    {
        $query = ClickpesaTransaction::withoutGlobalScopes()
            ->join('institutions', 'institutions.id', '=', 'clickpesa_transactions.institution_id')
            ->leftJoin('loans', 'loans.id', '=', 'clickpesa_transactions.loan_id')
            ->leftJoin('billing_invoices', 'billing_invoices.id', '=', 'clickpesa_transactions.billing_invoice_id')
            ->select(
                'clickpesa_transactions.*',
                'institutions.name as institution_name',
                'loans.loan_no as loan_no',
                'billing_invoices.invoice_no as invoice_no',
            );

        if ($request->filled('institution_id')) {
            $query->where('clickpesa_transactions.institution_id', $request->institution_id);
        }

        if ($request->filled('status')) {
            $query->where('clickpesa_transactions.status', $request->status);
        }

        if ($request->filled('q')) {
            $query->where(fn ($q) => $q->where('clickpesa_transactions.order_reference', 'like', "%{$request->q}%")->orWhere('loans.loan_no', 'like', "%{$request->q}%")->orWhere('billing_invoices.invoice_no', 'like', "%{$request->q}%"));
        }

        $cards = app(ListCards::class)->mobilePayments((clone $query)->select('clickpesa_transactions.status', 'clickpesa_transactions.amount')->toBase()->get());
        $transactions = $query->orderByDesc('clickpesa_transactions.id')->listing(search: false);
        $institutions = Institution::orderBy('name')->get(['id', 'name']);

        return view('saas.payments', compact('transactions', 'institutions', 'cards'));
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

        return back()->with(
            'success',
            "'".config("apps.{$request->app_key}.name")."' ".($install ? 'installed for' : 'removed from')." {$institution->name}."
        );
    }

    /** Set the HQ browsing context so the platform owner can operate a tenant. */
    public function contextSet(Request $request)
    {
        $request->validate(['institution_id' => ['required', 'exists:institutions,id']]);
        $institution = Institution::withoutGlobalScopes()->findOrFail($request->institution_id);
        session(['hq_tenant_id' => $institution->id]);

        if ($request->input('to') === 'mail') {
            return redirect()->to(route('settings.index').'#email');
        }
        $wanted = Tenant::wanted();
        session()->forget(Tenant::WANTED);

        return ($wanted ? redirect()->to($wanted['url']) : redirect()->route('home'))
            ->with('success', 'HQ context: now operating '.$institution->name.'.');
    }

    public function contextClear()
    {
        session()->forget('hq_tenant_id');

        return redirect()->route('home')
            ->with('success', 'HQ context cleared — back to platform-wide view.');
    }
}
