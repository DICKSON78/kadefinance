<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\Plan;
use App\Models\SavingsAccount;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    protected function institution(): ?Institution
    {
        return Tenant::institution()
            ?? Auth::user()?->institution;
    }

    public function usage(): array
    {
        $institution = $this->institution();
        if (! $institution) {
            return [];
        }

        $clients = Client::count();
        $branches = Branch::count();
        $users = User::where('institution_id', $institution->id)->count();
        $savings = SavingsAccount::count();
        $activeLoans = Loan::whereIn('status', ['Disbursed', 'Active'])->count();

        return [
            'clients' => ['label' => 'Clients', 'used' => $clients, 'pct' => $this->pct($clients, $institution->limit('clients_limit')), 'limit' => $institution->limit('clients_limit')],
            'branches' => ['label' => 'Branches', 'used' => $branches, 'pct' => $this->pct($branches, $institution->limit('branches_limit')), 'limit' => $institution->limit('branches_limit')],
            'users' => ['label' => 'Users', 'used' => $users, 'pct' => $this->pct($users, $institution->limit('users_limit')), 'limit' => $institution->limit('users_limit')],
            'savings' => ['label' => 'Savings Accounts', 'used' => $savings, 'pct' => $this->pct($savings, 999999), 'limit' => 999999],
            'activeLoans' => ['label' => 'Active Loans', 'used' => $activeLoans, 'pct' => $this->pct($activeLoans, 999999), 'limit' => 999999],
        ];
    }

    protected function pct(int $used, int $limit): int
    {
        if ($limit <= 0 || $limit >= PHP_INT_MAX) {
            return 0;
        }

        return (int) round($used / $limit * 100);
    }

    public function index()
    {
        $institution = $this->institution();
        $plans = ($institution ? Plan::availableTo($institution) : Plan::where('is_active', true))->orderBy('monthly_price')->get();

        if (! $institution) {
            return view('billing.index', [
                'institution' => null,
                'subscription' => null,
                'plans' => $plans,
                'invoices' => collect(),
                'usage' => [],
                'platformMode' => true,
                'onboardingChecklist' => [],
            ]);
        }

        $subscription = $institution->currentSubscription()->with('plan')->first();
        $invoices = $institution->invoices()->latest('issued_at')->get();

        return view('billing.index', [
            'institution' => $institution,
            'subscription' => $subscription,
            'plans' => $plans,
            'invoices' => $invoices,
            'usage' => $this->usage(),
            'platformMode' => false,
            'onboardingChecklist' => [
                'mfiTier' => in_array($institution->mfi_tier, ['Tier 2', 'Tier 3', 'Tier 4', 'VICOBA']),
                'botLicence' => ! empty($institution->bot_license_no),
                'tin' => ! empty($institution->tin_no),
                'planChosen' => $subscription && in_array($subscription->status, ['Trial', 'Active']),
            ],
        ]);
    }

    public function changePlan(Request $request, SubscriptionService $subscriptions)
    {
        $institution = $this->institution();
        if (! $institution) {
            return back()->with('error', 'Plans are managed per institution. Choose a tenant first.');
        }

        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
            'billing_months' => ['nullable', Rule::in([1, 12])],
        ]);
        $plan = Plan::availableTo($institution)->findOrFail($data['plan_id']);
        $invoice = $subscriptions->choose($institution, $plan, (int) ($data['billing_months'] ?? 1));
        $starts = ! $invoice || $invoice->status === 'Paid';

        $this->maybeCompleteOnboarding($institution);

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'UPDATE', 'entity_type' => 'Subscription',
            'entity_id' => $institution->id, 'entity_code' => $plan->code,
            'summary' => ($starts ? 'Started plan ' : 'Requested plan ').$plan->name.($invoice ? " (invoice {$invoice->invoice_no})" : ''),
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $institution->id,
        ]);

        return back()->with('success', $starts
            ? "You are now on {$plan->name}."
            : "Invoice {$invoice->invoice_no} for TZS ".number_format($invoice->amount)." is ready. {$plan->name} starts once it is paid.");
    }

    /** Issue the next renewal invoice now, for an institution that wants to pay early. */
    public function generateInvoice(SubscriptionService $subscriptions)
    {
        $subscription = $this->institution()?->currentSubscription()->first();

        if ($subscription?->status !== 'Active' || ! $subscription->end_date) {
            return back()->with('error', 'Choose a paid plan first; its invoice is created for you.');
        }

        return back()->with('success', 'Invoice '.$subscriptions->renewalInvoice($subscription)->invoice_no.' is ready for payment.');
    }

    public function markPaid(Request $request, BillingInvoice $invoice, SubscriptionService $subscriptions)
    {
        $data = $request->validate(['payment_method' => ['nullable', 'string', 'max:40']]);
        $subscriptions->pay($invoice, $data['payment_method'] ?? 'Bank Transfer');

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'PAY', 'entity_type' => 'BillingInvoice',
            'entity_id' => $invoice->id, 'entity_code' => $invoice->invoice_no,
            'summary' => 'Invoice paid: TZS '.number_format($invoice->amount, 2),
            'institution_id' => $invoice->institution_id,
        ]);

        return back()->with('success', 'Invoice '.$invoice->invoice_no.' marked as paid.');
    }

    protected function maybeCompleteOnboarding(Institution $institution): void
    {
        if (! $institution->onboarding_complete
            && in_array($institution->mfi_tier, ['Tier 2', 'Tier 3', 'Tier 4', 'VICOBA'])
            && ! empty($institution->bot_license_no)
            && ! empty($institution->tin_no)) {
            $institution->update(['onboarding_complete' => true]);
        }
    }
}
