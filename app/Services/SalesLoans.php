<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\LoanSale;
use App\Models\LoanSalesCheck;
use App\Models\RepaymentSchedule;
use App\Support\LoanPeriods;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Loans that a business repays with a part of what it sells. The installments are what those sales are expected to bring. */
class SalesLoans
{
    /** Periods until the expected sales have repaid the loan and its interest. */
    public function tenor(LoanProduct $product, float $amount, float $monthlySales): int
    {
        $terms = $product->loanTerms();
        $perPeriod = $monthlySales * (float) $product->sales_share / 100 / LoanPeriods::perMonth($terms['tenor_unit']);
        if ($perPeriod <= 0) {
            throw ValidationException::withMessages(['expected_sales' => 'Write what the business sells in a month.']);
        }
        $periods = 0;
        do {
            $periods++;
            $owed = array_sum(array_column(app(LoanScheduleCalculator::class)->rows($amount, ['tenor' => max($periods, max((int) $terms['grace_period_principal'], (int) $terms['grace_period_interest']) + 1)] + $terms), 'total'));
        } while ($perPeriod * $periods < $owed && $periods < 260);
        if ($perPeriod * $periods < $owed) {
            throw ValidationException::withMessages(['expected_sales' => 'These sales would never repay the loan.']);
        }

        return max($periods, (int) $product->min_duration);
    }

    /** @param  array{starts_on: string, ends_on: string, sales: float|string}  $data */
    public function report(Loan $loan, array $data, int $userId): LoanSale
    {
        if (LoanSale::where('loan_id', $loan->id)->whereDate('starts_on', '<=', $data['ends_on'])->whereDate('ends_on', '>=', $data['starts_on'])->exists()) {
            throw new \DomainException('Sales of some of these days are already written.');
        }
        $sale = LoanSale::create($data + ['institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'due' => round($data['sales'] * (float) $loan->sales_share / 100), 'created_by' => $userId]);
        AuditLog::record('SALES', $loan, $loan->loan_no, 'Sales of TZS '.number_format((float) $sale->sales).', TZS '.number_format((float) $sale->due).' for the loan');

        return $sale;
    }

    /** Sales reported so far ask for this much more than was paid since the payout. */
    public function due(Loan $loan): float
    {
        $asked = (float) LoanSale::where('loan_id', $loan->id)->sum('due');

        return $loan->isActive() ? round(min(app(RepaymentService::class)->payoffAmount($loan, today()), max(0, $asked - (float) $loan->repayments->whereNull('reversed_at')->sum('amount'))), 2) : 0.0;
    }

    /**
     * Compares each finished period with what was expected of it.
     *
     * @return list<LoanSalesCheck> The new ones that fell short.
     */
    public function check(Loan $loan, Carbon $asOf): array
    {
        $done = LoanSalesCheck::withoutGlobalScopes()->where('loan_id', $loan->id)->get()->keyBy(fn (LoanSalesCheck $check) => $check->ends_on->toDateString());
        $from = $loan->disbursement_date;
        $short = [];
        foreach (RepaymentSchedule::withoutGlobalScopes()->where('loan_id', $loan->id)->whereNotNull('due_date')->whereDate('due_date', '<', $asOf)->orderBy('due_date')->get() as $row) {
            if (! $done->has($row->due_date->toDateString()) && $row->due_date->gt($from)) {
                $received = (float) LoanRepayment::withoutGlobalScopes()->where('loan_id', $loan->id)->whereNull('reversed_at')->whereDate('payment_date', '>', $from)->whereDate('payment_date', '<=', $row->due_date)->sum('amount');
                $part = $row->total > 0 ? $received / $row->total * 100 : 100;
                $check = LoanSalesCheck::create(['institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'starts_on' => $from->copy()->addDay()->toDateString(), 'ends_on' => $row->due_date->toDateString(), 'expected' => $row->total, 'received' => $received,
                    'result' => match (true) {
                        $part < (float) $loan->sales_breach_pct => 'Breach',
                        $part < (float) $loan->sales_near_pct => 'Near',
                        default => 'Good',
                    }]);
                if ($check->result !== 'Good') {
                    $short[] = $check;
                }
            }
            $from = $row->due_date;
        }

        return $short;
    }
}
