<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Client;
use App\Models\BillingInvoice;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\Plan;
use App\Models\SavingsAccount;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BillingController extends Controller
{
    protected function institution(): ?Institution
    {
        return \App\Support\Tenant::institution()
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
        $plans = Plan::where('is_active', true)->orderBy('monthly_price')->get();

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

    public function changePlan(Request $request)
    {
        $data = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
        ]);

        $plan = Plan::where('is_active', true)->findOrFail($data['plan_id']);
        $institution = $this->institution();
        if (! $institution) {
            return back()->with('error', 'Plans are managed per institution. Use the SaaS Console to change a tenant plan.');
        }
        $month = now()->format('Y-m');

        Subscription::where('institution_id', $institution->id)
            ->whereIn('status', ['Trial', 'Active'])
            ->update(['status' => 'Cancelled']);

        $subscription = Subscription::create([
            'institution_id' => $institution->id,
            'plan_id' => $plan->id,
            'start_date' => today(),
            'trial_ends_at' => null,
            'end_date' => null,
            'status' => 'Active',
            'price_per_month' => $plan->monthly_price,
        ]);

        if ($plan->monthly_price > 0) {
            BillingInvoice::firstOrCreate(
                ['institution_id' => $institution->id, 'billing_period' => $month],
                [
                    'subscription_id' => $subscription->id,
                    'invoice_no' => 'INV-' . date('Y') . '-' . str_pad((BillingInvoice::max('id') ?? 0) + 1, 4, '0', STR_PAD_LEFT),
                    'period_note' => null,
                    'amount' => $plan->monthly_price,
                    'status' => 'Pending',
                    'issued_at' => today(),
                    'due_date' => today()->addDays(14),
                    'notes' => ucfirst(strtolower($plan->name)) . ' plan — ' . now()->format('F Y'),
                ]
            );
        }

        $this->maybeCompleteOnboarding($institution);

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'UPDATE', 'entity_type' => 'Subscription',
            'entity_id' => $subscription->id, 'entity_code' => $plan->code,
            'summary' => "Changed plan to {$plan->name} (TZS " . number_format($plan->monthly_price) . '/mo)',
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $institution->id,
        ]);

        return back()->with('success', 'Plan updated to ' . $plan->name . '. ' . ($plan->monthly_price > 0 ? 'An invoice for TZS ' . number_format($plan->monthly_price) . ' has been issued.' : ''));
    }

    public function generateInvoice(Request $request)
    {
        $request->validate(['billing_period' => ['required', 'date_format:Y-m']]);
        $institution = $this->institution();
        if (! $institution) {
            return back()->with('error', 'Invoices are managed per institution. Use the SaaS Console.');
        }
        $subscription = $institution->currentSubscription()->first();

        $amount = (float) ($subscription?->price_per_month ?? 0);
        $trial = $amount == 0;

        $invoice = BillingInvoice::firstOrCreate(
            ['institution_id' => $institution->id, 'billing_period' => $request->input('billing_period')],
            [
                'subscription_id' => $subscription?->id,
                'invoice_no' => 'INV-' . date('Y') . '-' . str_pad((BillingInvoice::max('id') ?? 0) + 1, 4, '0', STR_PAD_LEFT),
                'amount' => $amount,
                'status' => $trial ? 'Paid' : 'Pending',
                'issued_at' => today(),
                'due_date' => today()->addDays(14),
                'paid_at' => $trial ? today() : null,
                'payment_method' => $trial ? 'Trial' : null,
                'notes' => 'Subscription month ' . $request->input('billing_period'),
            ]
        );

        return back()->with('success', 'Invoice ' . $invoice->invoice_no . ' created for ' . $request->input('billing_period') . '.');
    }

    public function markPaid(Request $request, BillingInvoice $invoice)
    {
        $request->validate(['payment_method' => ['nullable', 'string', 'max:40']]);

        $invoice->update([
            'status' => 'Paid',
            'paid_at' => today(),
            'payment_method' => $request->input('payment_method') ?? 'Bank Transfer',
        ]);

        return back()->with('success', 'Invoice ' . $invoice->invoice_no . ' marked as paid.');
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