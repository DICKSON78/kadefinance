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
use Carbon\Carbon;
use Illuminate\Http\Request;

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
        $collected = LoanRepayment::withoutGlobalScopes()->sum('amount');
        $outstanding = RepaymentSchedule::withoutGlobalScopes()->whereIn('status', ['Pending', 'Partially_Paid'])->sum('balance');

        $activeSubscriptions = Subscription::withoutGlobalScopes()->where('status', 'Active')->count();
        $mrr = Subscription::withoutGlobalScopes()->where('status', 'Active')->sum('price_per_month');
        $trialsEndingSoon = Subscription::withoutGlobalScopes()
            ->where('status', 'Trial')
            ->where('trial_ends_at', '<=', now()->addDays(30))
            ->where('trial_ends_at', '>=', now())
            ->count();
        $invoicesOutstanding = BillingInvoice::withoutGlobalScopes()->where('status', 'Pending')->sum('amount');

        $mobilePayments = ClickpesaTransaction::withoutGlobalScopes()->count();
        $mobilePaymentsProcessing = ClickpesaTransaction::withoutGlobalScopes()->whereIn('status', ['Pending', 'Processing'])->count();
        $mobilePaymentsSuccess = ClickpesaTransaction::withoutGlobalScopes()->where('status', 'Success')->sum('amount');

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
            'topInstitutions',
        ));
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
            $institution->subscription = Subscription::withoutGlobalScopes()
                ->with(['plan'])
                ->where('institution_id', $institution->id)
                ->latest('start_date')
                ->first();

            return $institution;
        });

        return view('saas.institutions', compact('institutions'));
    }

    public function institutionShow(Request $request, Institution $institution)
    {
        $institution->user_count = User::where('institution_id', $institution->id)->count();
        $institution->client_count = Client::withoutGlobalScopes()->where('institution_id', $institution->id)->count();
        $institution->loan_count = Loan::withoutGlobalScopes()->where('institution_id', $institution->id)->count();
        $institution->outstanding = RepaymentSchedule::withoutGlobalScopes()->where('institution_id', $institution->id)->whereIn('status', ['Pending', 'Partially_Paid'])->sum('balance');

        $subscription = Subscription::withoutGlobalScopes()
            ->with(['plan'])
            ->where('institution_id', $institution->id)
            ->latest('start_date')
            ->first();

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
            ->select('clickpesa_transactions.*', 'loans.loan_no as loan_no')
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
        InstitutionSetting::setValue($institution->id, 'clickpesa_api_key', trim((string) $request->clickpesa_api_key));
        InstitutionSetting::setValue($institution->id, 'clickpesa_webhook_secret', trim((string) $request->clickpesa_webhook_secret));

        return back()->with('success', 'Mobile payment (Clickpesa) settings saved for ' . $institution->name . '.');
    }

    public function payments(Request $request)
    {
        $query = ClickpesaTransaction::withoutGlobalScopes()
            ->join('institutions', 'institutions.id', '=', 'clickpesa_transactions.institution_id')
            ->leftJoin('loans', 'loans.id', '=', 'clickpesa_transactions.loan_id')
            ->select(
                'clickpesa_transactions.*',
                'institutions.name as institution_name',
                'loans.loan_no as loan_no',
            );

        if ($request->filled('institution_id')) {
            $query->where('clickpesa_transactions.institution_id', $request->institution_id);
        }

        if ($request->filled('status')) {
            $query->where('clickpesa_transactions.status', $request->status);
        }

        if ($request->filled('q')) {
            $query->where(fn ($q) => $q->where('clickpesa_transactions.order_reference', 'like', "%{$request->q}%")->orWhere('loans.loan_no', 'like', "%{$request->q}%"));
        }

        $transactions = $query->orderByDesc('clickpesa_transactions.id')->paginate(25)->withQueryString();
        $institutions = Institution::orderBy('name')->get(['id', 'name']);

        return view('saas.payments', compact('transactions', 'institutions'));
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

        return back()->with('success', "Plan '{$plan->name}' " . ($plan->is_active ? 'activated' : 'deactivated') . '.');
    }

    private function featuresFromRequest(Request $request): array
    {
        $boolFeatures = [
            'payroll', 'compliance', 'vicoba', 'savings', 'reports',
            'csv_export', 'pdf_reports', 'ai_credit_score', 'billing_saas',
        ];

        $features = [
            'clients_limit' => (int) max(0, $request->input('limit_clients', 0)),
            'branches_limit' => (int) max(0, $request->input('limit_branches', 0)),
            'users_limit' => (int) max(0, $request->input('limit_users', 0)),
        ];

        foreach ($boolFeatures as $key) {
            $features[$key] = $request->boolean('feature_' . $key);
        }

        return $features;
    }

    /** App catalogue: install/uninstall any mini-app per institution platform-wide. */
    public function apps()
    {
        $catalogue = collect(config('apps'))->sortBy(fn ($app) => $app['menu-order'] ?? 999);
        $institutions = Institution::withoutGlobalScopes()->orderBy('name')->get(['id', 'name']);
        $rows = InstitutionApps::withoutGlobalScopes()->get(['institution_id', 'app_key', 'installed']);

        return view('saas.apps', compact('catalogue', 'institutions', 'rows'));
    }

    public function appToggle(Request $request)
    {
        $request->validate([
            'institution_id' => ['required', 'exists:institutions,id'],
            'app_key' => ['required', 'string'],
        ]);

        if (! config('apps.' . $request->app_key)) {
            return back()->with('error', 'Unknown app "' . $request->app_key . '".');
        }

        $install = (bool) $request->input('installed');
        $institution = Institution::withoutGlobalScopes()->findOrFail($request->institution_id);

        InstitutionApps::withoutGlobalScopes()->updateOrCreate(
            ['institution_id' => $institution->id, 'app_key' => $request->app_key],
            [
                'installed' => $install,
                'installed_at' => $install ? now() : null,
                'uninstalled_at' => $install ? null : now(),
            ]
        );

        return back()->with(
            'success',
            "'" . config("apps.{$request->app_key}.name") . "' " . ($install ? 'installed for' : 'removed from') . " {$institution->name}."
        );
    }

    /** Set the HQ browsing context so the platform owner can operate a tenant. */
    public function contextSet(Request $request)
    {
        $request->validate(['institution_id' => ['required', 'exists:institutions,id']]);
        $institution = Institution::withoutGlobalScopes()->findOrFail($request->institution_id);
        session(['hq_tenant_id' => $institution->id]);

        return redirect()->route('dashboard')
            ->with('success', 'HQ context: now operating ' . $institution->name . '.');
    }

    public function contextClear()
    {
        session()->forget('hq_tenant_id');

        return redirect()->route('dashboard')
            ->with('success', 'HQ context cleared — back to platform-wide view.');
    }
}