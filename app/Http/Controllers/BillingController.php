<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Institution;
use App\Models\InstitutionType;
use App\Models\Loan;
use App\Models\Plan;
use App\Models\SavingsAccount;
use App\Models\User;
use App\Services\ClickpesaService;
use App\Services\GatewayPayments;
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
            'canPayByPhone' => app(ClickpesaService::class)->isConfigured(GatewayPayments::PLATFORM),
            'waiting' => app(GatewayPayments::class)->waitingFor($invoices->pluck('id')),
            'onboardingChecklist' => [
                'mfiTier' => array_key_exists((string) $institution->mfi_tier, InstitutionType::ABOUT),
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

    /** Send a mobile money prompt for an invoice to the phone that will pay it. */
    public function payByPhone(Request $request, int $invoice, GatewayPayments $payments)
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20', 'regex:/^(\D*\d){9,12}\D*$/']], ['phone.regex' => 'Enter the phone number that will pay, such as 0712 345 678.']);
        $invoice = $this->institution()?->invoices()->findOrFail($invoice) ?? abort(404);
        $transaction = $payments->requestInvoice($invoice, $data['phone'], Auth::id());
        AuditLog::record('PAY', $invoice, $invoice->invoice_no, 'Mobile money request sent to '.$transaction->phone);

        return match ($transaction->status) {
            'Success' => back()->with('success', "Invoice {$invoice->invoice_no} is paid. Thank you."),
            'Failed' => back()->withErrors(['phone' => 'The payment did not go through'.($transaction->message ? ': '.$transaction->message : '.')]),
            default => back()->with('info', "Check {$transaction->phone} and enter your PIN to pay invoice {$invoice->invoice_no}."),
        };
    }

    /** Ask the gateway about a payment that is still waiting. */
    public function checkPayment(int $invoice, GatewayPayments $payments)
    {
        $invoice = $this->institution()?->invoices()->findOrFail($invoice) ?? abort(404);
        $transaction = $payments->waitingFor(collect([$invoice->id]))->first();
        $answer = $transaction ? $payments->confirm($transaction) : [];

        return match (true) {
            $invoice->refresh()->status === 'Paid' => back()->with('success', "Invoice {$invoice->invoice_no} is paid. Thank you."),
            $answer === null => back()->with('error', 'The payment company did not answer. We keep checking by ourselves.'),
            $transaction?->refresh()->status === 'Failed' => back()->withErrors(['phone' => 'The payment did not go through. You can send it again.']),
            default => back()->with('info', 'Not paid yet. Enter your PIN on the phone, then check again.'),
        };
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
            && array_key_exists((string) $institution->mfi_tier, InstitutionType::ABOUT)
            && ! empty($institution->bot_license_no)
            && ! empty($institution->tin_no)) {
            $institution->update(['onboarding_complete' => true]);
        }
    }
}
