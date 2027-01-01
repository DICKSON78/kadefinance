<?php

namespace App\Services;

use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Institution;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The life of a subscription: trial, plan choice, payment and renewal. A paid
 * plan only starts, or continues, when its invoice is paid.
 */
class SubscriptionService
{
    private const UNPAID = ['Pending', 'Overdue'];

    public function startTrial(Institution $institution): Subscription
    {
        $plan = Plan::firstOrCreate(['code' => 'TRIAL'], [
            'name' => 'Trial Community',
            'monthly_price' => 0,
            'annual_discount_pct' => 0,
            'features' => (new Plan)->features(),
            'is_active' => true,
        ]);

        return Subscription::create([
            'institution_id' => $institution->id,
            'plan_id' => $plan->id,
            'start_date' => today(),
            'trial_ends_at' => today()->addDays(config('saas.trial_days')),
            'status' => 'Trial',
            'price_per_month' => 0,
        ]);
    }

    /**
     * Ask for a plan. A paid plan returns the invoice that starts it; the
     * current plan stays in use until then. A free plan starts at once.
     */
    public function choose(Institution $institution, Plan $plan, int $months = 1): ?BillingInvoice
    {
        $this->ensureFits($institution, $plan);

        return DB::transaction(function () use ($institution, $plan, $months) {
            Institution::whereKey($institution->id)->lockForUpdate()->first();
            $current = $institution->currentSubscription()->first();

            if ($plan->monthly_price <= 0) {
                $this->startFreePlan($institution, $plan);

                return null;
            }

            if ($current?->status === 'Active' && $current->plan_id === $plan->id && $current->billing_months === $months && ! $current->isLapsed()) {
                throw ValidationException::withMessages(['plan_id' => 'You are already on this plan.']);
            }

            $this->cancel($this->subscriptions($institution)->where('status', 'Pending')->get());

            $monthly = round($plan->monthly_price * ($months === 12 ? 1 - $plan->annual_discount_pct / 100 : 1), 2);
            $subscription = Subscription::create([
                'institution_id' => $institution->id,
                'plan_id' => $plan->id,
                'start_date' => today(),
                'status' => 'Pending',
                'price_per_month' => $monthly,
                'billing_months' => $months,
            ]);

            $credit = $this->unusedCredit($current);
            $invoice = $this->invoice($subscription, max(0, $monthly * $months - $credit), today()->addDays(config('saas.grace_days')),
                "{$plan->name}, {$months} month(s)".($credit > 0 ? ', less TZS '.number_format($credit).' unused on the current plan' : ''));

            if ($invoice->amount <= 0) {
                $this->pay($invoice, 'Credit');
            }

            return $invoice->refresh();
        });
    }

    /** Record payment of an invoice and give the institution the time it bought. */
    public function pay(BillingInvoice $invoice, string $method): void
    {
        DB::transaction(function () use ($invoice, $method) {
            $invoice = BillingInvoice::withoutGlobalScopes()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (! in_array($invoice->status, self::UNPAID, true)) {
                throw ValidationException::withMessages(['invoice' => "Invoice {$invoice->invoice_no} is already ".strtolower($invoice->status).'.']);
            }

            $invoice->update(['status' => 'Paid', 'paid_at' => today(), 'payment_method' => $method]);

            $subscription = Subscription::withoutGlobalScopes()->find($invoice->subscription_id);
            if (! $subscription) {
                app(SupportDesk::class)->paid($invoice);

                return;
            }

            // A renewal continues from the paid date; a new or lapsed plan starts today.
            $renews = $subscription->status === 'Active' && $subscription->end_date && ! $subscription->isLapsed();
            $from = $renews ? $subscription->end_date->copy() : today();

            $subscription->update([
                'status' => 'Active',
                'start_date' => $renews ? $subscription->start_date : today(),
                'end_date' => $from->addMonthsNoOverflow($subscription->billing_months),
            ]);

            $this->cancel($this->subscriptions($subscription->institution_id)
                ->whereKeyNot($subscription->id)->whereIn('status', ['Trial', 'Active', 'Pending'])->get());
        });
    }

    /** The unpaid invoice that extends a paid plan, issued once per period. */
    public function renewalInvoice(Subscription $subscription): BillingInvoice
    {
        $unpaid = $this->invoices($subscription)->whereIn('status', self::UNPAID)->first();

        return $unpaid ?? $this->invoice(
            $subscription,
            $subscription->price_per_month * $subscription->billing_months,
            $subscription->end_date->copy()->max(today()),
            "Renewal, {$subscription->billing_months} month(s) from ".$subscription->end_date->format('d M Y'),
        );
    }

    /** Something outside the plan, paid once. */
    public function extraInvoice(Institution $institution, float $amount, string $notes): BillingInvoice
    {
        return $this->bill(['institution_id' => $institution->id, 'billing_period' => today()->format('Y-m'), 'due_date' => today()->addDays(config('saas.grace_days'))], $amount, $notes);
    }

    /** @return array{issued: int, overdue: int} */
    public function runDaily(): array
    {
        $due = Subscription::withoutGlobalScopes()
            ->where('status', 'Active')->where('price_per_month', '>', 0)
            ->whereDate('end_date', '<=', today()->addDays(config('saas.invoice_days_before')))
            ->get()->filter(fn (Subscription $subscription) => $this->invoices($subscription)->whereIn('status', self::UNPAID)->doesntExist());

        foreach ($due as $subscription) {
            $invoice = $this->renewalInvoice($subscription);
            app(Alerts::class)->invoiceIssued($invoice->institution_id, $invoice->invoice_no, (float) $invoice->amount);
        }

        return [
            'issued' => $due->count(),
            'overdue' => BillingInvoice::withoutGlobalScopes()->where('status', 'Pending')->whereDate('due_date', '<', today())->update(['status' => 'Overdue']),
        ];
    }

    /** @return array<string, int> Records counted against each plan limit. */
    public function usage(Institution $institution): array
    {
        return [
            'clients_limit' => Client::withoutGlobalScopes()->where('institution_id', $institution->id)->count(),
            'branches_limit' => Branch::withoutGlobalScopes()->where('institution_id', $institution->id)->count(),
            'users_limit' => User::where('institution_id', $institution->id)->count(),
        ];
    }

    /** Refuse a new record once the plan's limit is reached. */
    public function ensureCapacity(?Institution $institution, string $limit): void
    {
        if ($institution && $this->usage($institution)[$limit] >= $institution->limit($limit)) {
            $what = str_replace('_limit', '', $limit);

            throw ValidationException::withMessages([
                'general' => "Your plan allows {$institution->limit($limit)} {$what}. Upgrade the plan to add more.",
            ]);
        }
    }

    private function ensureFits(Institution $institution, Plan $plan): void
    {
        foreach ($this->usage($institution) as $limit => $used) {
            $extra = $limit === 'branches_limit' ? (int) $institution->extra_branches : 0;
            if ($used - $extra > $plan->limit($limit)) {
                $what = str_replace('_limit', '', $limit);

                throw ValidationException::withMessages([
                    'plan_id' => "{$plan->name} allows {$plan->limit($limit)} {$what}, but you have {$used}.",
                ]);
            }
        }
    }

    private function startFreePlan(Institution $institution, Plan $plan): void
    {
        // Otherwise a free trial could be started again and again.
        if ($plan->code === 'TRIAL' || $this->subscriptions($institution)->where('plan_id', $plan->id)->exists()) {
            throw ValidationException::withMessages(['plan_id' => "{$plan->name} can only be used once."]);
        }

        $this->cancel($this->subscriptions($institution)->whereIn('status', ['Trial', 'Active', 'Pending'])->get());

        Subscription::create([
            'institution_id' => $institution->id,
            'plan_id' => $plan->id,
            'start_date' => today(),
            'status' => 'Active',
            'price_per_month' => 0,
        ]);
    }

    /** Value of the paid days that a change of plan would leave unused. */
    private function unusedCredit(?Subscription $current): float
    {
        if ($current?->status !== 'Active' || ! $current->end_date?->isFuture()) {
            return 0;
        }

        return round($current->price_per_month * today()->diffInDays($current->end_date) / 30);
    }

    private function invoice(Subscription $subscription, float $amount, \DateTimeInterface $due, string $notes): BillingInvoice
    {
        return $this->bill([
            'institution_id' => $subscription->institution_id,
            'subscription_id' => $subscription->id,
            'billing_period' => ($subscription->end_date ?? today())->format('Y-m'),
            'due_date' => $due,
        ], $amount, $notes);
    }

    /** @param  array<string, mixed>  $for */
    private function bill(array $for, float $amount, string $notes): BillingInvoice
    {
        return BillingInvoice::create($for + [
            'invoice_no' => 'INV-'.date('Y').'-'.str_pad((BillingInvoice::withoutGlobalScopes()->max('id') ?? 0) + 1, 4, '0', STR_PAD_LEFT),
            'amount' => round($amount, 2),
            'status' => 'Pending',
            'issued_at' => today(),
            'notes' => $notes,
        ]);
    }

    /** @param  iterable<Subscription>  $subscriptions */
    private function cancel(iterable $subscriptions): void
    {
        foreach ($subscriptions as $subscription) {
            $subscription->update(['status' => 'Cancelled']);
            $this->invoices($subscription)->whereIn('status', self::UNPAID)->update(['status' => 'Cancelled']);
        }
    }

    private function subscriptions(Institution|int $institution)
    {
        return Subscription::withoutGlobalScopes()->where('institution_id', $institution instanceof Institution ? $institution->id : $institution);
    }

    private function invoices(Subscription $subscription)
    {
        return BillingInvoice::withoutGlobalScopes()->where('subscription_id', $subscription->id);
    }
}
