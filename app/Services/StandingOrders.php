<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\SavingsAccount;
use App\Models\StandingOrder;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Carries out standing orders: installments and transfers that savers asked to be paid by themselves. */
class StandingOrders
{
    public function __construct(private readonly SavingsService $savings) {}

    /** @return Collection<int, StandingOrder> Orders whose day has come, loans before transfers. */
    public function due(Carbon $date): Collection
    {
        return StandingOrder::withoutGlobalScopes()->running()->whereDate('next_on', '<=', $date)->orderByRaw('loan_id is null')->orderBy('id')->get();
    }

    /** Pays one order. What could not be paid is written on it and tried again the next night. */
    public function run(StandingOrder $order, Carbon $date): bool
    {
        if ($order->ends_on?->lt($date)) {
            $order->update(['stopped_at' => now(), 'last_result' => 'Its last day has passed']);

            return false;
        }
        if ($order->loan_id && ! in_array($order->loan?->status, ['Disbursed', 'Active'], true)) {
            $order->update(['stopped_at' => now(), 'last_result' => 'The loan is over']);

            return false;
        }

        try {
            $paid = DB::transaction(fn (): float => $order->loan_id ? $this->payLoan($order, $date) : $this->transfer($order));
        } catch (\DomainException $e) {
            $order->update(['last_on' => $date->toDateString(), 'last_failed' => true, 'last_result' => mb_substr($e->getMessage(), 0, 255)]);

            return false;
        }
        if ($paid <= 0) {
            return false;
        }
        $missing = $order->loan_id && $order->every === StandingOrder::WHEN_DUE ? max(0, $this->dueOn($order->loan->refresh(), $date)) : 0;
        $order->update(['last_on' => $date->toDateString(), 'last_failed' => $missing > 0, 'last_result' => 'TZS '.number_format($paid).' paid'.($missing > 0 ? ', TZS '.number_format($missing).' was not covered' : ''), 'next_on' => $this->next($order, $date)]);

        return true;
    }

    private function payLoan(StandingOrder $order, Carbon $date): float
    {
        $loan = $order->loan;
        $wanted = $order->every === StandingOrder::WHEN_DUE ? $this->dueOn($loan, $date) : (float) $order->amount;
        if ($wanted <= 0) {
            return 0.0;
        }
        $account = SavingsAccount::withoutGlobalScopes()->whereKey($order->savings_account_id)->lockForUpdate()->firstOrFail();
        $free = floor($account->freeToHold());
        $amount = min(ceil($wanted), $free, app(RepaymentService::class)->payoffAmount($loan, today()));
        if ($amount < 1) {
            throw new \DomainException('The account has no money free for the TZS '.number_format(ceil($wanted)).' that is due.');
        }
        $this->savings->payLoan($account, $loan, $amount, (int) $order->created_by);

        return $amount;
    }

    private function transfer(StandingOrder $order): float
    {
        $this->savings->transfer($order->account()->withoutGlobalScopes()->firstOrFail(), $order->toAccount()->withoutGlobalScopes()->firstOrFail(), (float) $order->amount, 'Standing order', (int) $order->created_by);

        return (float) $order->amount;
    }

    private function dueOn(Loan $loan, Carbon $date): float
    {
        return (float) $loan->schedules()->withoutGlobalScopes()->whereDate('due_date', '<=', $date)->sum('balance');
    }

    private function next(StandingOrder $order, Carbon $date): string
    {
        if ($order->every === StandingOrder::WHEN_DUE) {
            return $date->copy()->addDay()->toDateString();
        }
        $next = $order->next_on->copy();
        while ($next->lte($date)) {
            $order->every === 'week' ? $next->addWeek() : $next->addMonthNoOverflow();
        }

        return $next->toDateString();
    }
}
