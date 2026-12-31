<?php

namespace App\Services;

use App\Models\Coa;
use App\Models\FixedDeposit;
use App\Models\InstitutionSetting;
use App\Models\JournalEntryLine;
use App\Models\Loan;
use App\Models\LoanPayout;
use App\Models\LoanRepayment;
use App\Models\RecurringDeposit;
use App\Models\RepaymentSchedule;
use App\Models\SavingsAccount;
use App\Models\SupplierBill;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Money that should come in and go out, by when. Where more goes out than comes in and
 * what is at hand does not cover it, the institution runs dry.
 */
class CashAhead
{
    /** Share of savings on demand that clients leave with us, in percent. */
    public const SETTING = 'savings_that_stay_pct';

    /** Column => the months it ends after; null for all that comes later. */
    public const BANDS = ['m1' => 1, 'm3' => 3, 'm6' => 6, 'y1' => 12, 'y3' => 36, 'later' => null];

    public const NAMES = ['m1' => 'Within 1 month', 'm3' => '1 to 3 months', 'm6' => '3 to 6 months', 'y1' => '6 to 12 months', 'y3' => '1 to 3 years', 'later' => 'After 3 years'];

    public function __construct(private BranchCash $cash) {}

    /**
     * @return array{in: array<string, array<string, float>>, out: array<string, array<string, float>>, totalIn: array<string, float>, totalOut: array<string, float>, gap: array<string, float>, left: array<string, float>, late: float, start: float}
     */
    public function look(int $institutionId, ?int $branchId = null): array
    {
        $today = CarbonImmutable::today();
        $in = array_fill_keys(['Principal of loans', 'Interest and fees of loans', 'Contributions to recurring deposits'], $this->empty());
        $out = array_fill_keys(['Fixed deposits that end', 'Recurring deposits that end', 'Savings clients can take', 'Loans to pay out', 'Lending partners', 'Suppliers'], $this->empty());
        $late = 0.0;

        foreach ($this->installments($branchId) as [$loan, $schedule]) {
            $principal = max(0, (float) $schedule->principal - (float) $schedule->paid_principal);
            $interest = max(0, (float) $schedule->interest - (float) $schedule->paid_interest);
            $fees = max(0, (float) $schedule->fees - (float) $schedule->paid_fees);
            if ($schedule->due_date->lt($today)) {
                // Nobody knows when late money comes, so nothing is built on it.
                $late += $principal + $interest + $fees;

                continue;
            }
            $band = $this->band($schedule->due_date, $today);
            $in['Principal of loans'][$band] += $principal;
            $in['Interest and fees of loans'][$band] += $interest + $fees;
            $out['Lending partners'][$band] += $loan->partnerPrincipal($principal) + $loan->partnerInterest($interest) + $loan->partnerFees($fees);
        }

        $at = fn ($query) => $query->when($branchId, fn ($query) => $query->where('branch_id', $branchId));
        foreach (FixedDeposit::where('status', 'Active')->tap($at)->lazyById(200) as $deposit) {
            $out['Fixed deposits that end'][$this->band($deposit->maturity_date, $today)] += (float) $deposit->principal_amount + (float) $deposit->expected_interest - (float) $deposit->interest_paid_out;
        }
        foreach (RecurringDeposit::where('status', 'Active')->with('installments')->tap($at)->lazyById(200) as $deposit) {
            $this->recurring($deposit, $today, $in['Contributions to recurring deposits'], $out['Recurring deposits that end']);
        }

        $savings = (float) SavingsAccount::where('status', 'Active')->where('balance', '>', 0)->tap($at)->sum('balance');
        $stays = $savings * min(100, max(0, (float) InstitutionSetting::getValue($institutionId, self::SETTING, 0))) / 100;
        $out['Savings clients can take']['m1'] += $savings - $stays;
        $out['Savings clients can take']['later'] += $stays;

        $out['Loans to pay out']['m1'] += (float) Loan::where('status', 'Approved')->tap($at)->get()->sum(fn (Loan $loan) => max(0, (float) $loan->approved_amount - $loan->deductions()));
        foreach (LoanPayout::whereNull('paid_on')->whereHas('loan', fn ($loan) => $loan->whereIn('status', ['Disbursed', 'Active'])->tap($at))->get() as $part) {
            $out['Loans to pay out'][$this->band($part->planned_on, $today)] += (float) $part->amount;
        }
        foreach (SupplierBill::whereNull('reversed_at')->whereColumn('paid', '<', 'amount')->tap($at)->get() as $bill) {
            $out['Suppliers'][$this->band($bill->due_date ?? $bill->bill_date, $today)] += (float) $bill->amount - (float) $bill->paid;
        }

        $totalIn = $this->totals($in);
        $totalOut = $this->totals($out);
        $start = round($branchId ? ($this->cash->holdings()[$branchId] ?? 0.0) : $this->atHand(), 2);
        $running = $start;
        $gap = $left = [];
        foreach (array_keys(self::BANDS) as $band) {
            $gap[$band] = round($totalIn[$band] - $totalOut[$band], 2);
            $running = $left[$band] = round($running + $gap[$band], 2);
        }

        return ['in' => $this->used($in), 'out' => $this->used($out), 'totalIn' => $totalIn, 'totalOut' => $totalOut, 'gap' => $gap, 'left' => $left, 'late' => round($late, 2), 'start' => $start];
    }

    /**
     * What came and what should have come on loans, month by month.
     *
     * @return list<array{month: CarbonImmutable, due: float, principal: float, interest: float, other: float, received: float, paidOut: float}>
     */
    public function past(int $months, ?int $branchId = null): array
    {
        $rows = [];
        $loans = fn ($query) => $query->when($branchId, fn ($query) => $query->where('branch_id', $branchId));
        for ($back = $months - 1; $back >= 0; $back--) {
            $month = CarbonImmutable::today()->startOfMonth()->subMonthsNoOverflow($back);
            $between = [$month->toDateString(), $month->endOfMonth()->toDateString()];
            $paid = LoanRepayment::whereNull('reversed_at')->whereHas('loan', $loans)->whereDate('payment_date', '>=', $between[0])->whereDate('payment_date', '<=', $between[1])->toBase()
                ->selectRaw('COALESCE(SUM(principal), 0) as principal, COALESCE(SUM(interest), 0) as interest, COALESCE(SUM(fees + penalty), 0) as other, COALESCE(SUM(amount), 0) as amount')->first();
            $rows[] = [
                'month' => $month,
                'due' => (float) RepaymentSchedule::whereHas('loan', fn ($query) => $loans($query)->whereIn('status', ['Disbursed', 'Active', 'Paid']))->whereDate('due_date', '>=', $between[0])->whereDate('due_date', '<=', $between[1])->toBase()->selectRaw('COALESCE(SUM(principal + interest + fees), 0) as due')->value('due'),
                'principal' => (float) $paid->principal, 'interest' => (float) $paid->interest, 'other' => (float) $paid->other, 'received' => (float) $paid->amount,
                'paidOut' => (float) $loans(Loan::whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off']))->whereDate('disbursement_date', '>=', $between[0])->whereDate('disbursement_date', '<=', $between[1])->sum('disbursed_amount'),
            ];
        }

        return $rows;
    }

    /** @return iterable<list<mixed>> One line for each loan and band, for a spreadsheet. */
    public function byLoan(?int $branchId = null): iterable
    {
        yield ['Loan', 'Borrower', 'Product', 'When', 'Principal', 'Interest', 'Fees', 'Penalty', 'Total'];
        $today = CarbonImmutable::today();
        $sums = [];
        foreach ($this->installments($branchId) as [$loan, $schedule]) {
            $band = $schedule->due_date->lt($today) ? 'late' : $this->band($schedule->due_date, $today);
            $sums[$loan->id] ??= [$loan, []];
            $sums[$loan->id][1][$band] ??= [0.0, 0.0, 0.0, 0.0];
            foreach ([$schedule->principal - $schedule->paid_principal, $schedule->interest - $schedule->paid_interest, $schedule->fees - $schedule->paid_fees, $schedule->penalty - $schedule->paid_penalty] as $i => $amount) {
                $sums[$loan->id][1][$band][$i] += max(0, (float) $amount);
            }
        }
        foreach ($sums as [$loan, $bands]) {
            foreach (['late' => 'Late now'] + self::NAMES as $band => $name) {
                if (isset($bands[$band])) {
                    yield [$loan->loan_no, $loan->client?->full_name, $loan->product?->name, $name, ...array_map(fn (float $amount) => round($amount, 2), $bands[$band]), round(array_sum($bands[$band]), 2)];
                }
            }
        }
    }

    /** @return iterable<array{0: Loan, 1: RepaymentSchedule}> Every installment that is not fully paid. */
    private function installments(?int $branchId): iterable
    {
        $loans = Loan::whereIn('status', ['Disbursed', 'Active'])->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->with(['client', 'product', 'schedules' => fn ($query) => $query->where('balance', '>', 0)->orderBy('due_date')])->lazyById(200);
        foreach ($loans as $loan) {
            foreach ($loan->schedules as $schedule) {
                yield [$loan, $schedule];
            }
        }
    }

    /**
     * @param  array<string, float>  $in
     * @param  array<string, float>  $out
     */
    private function recurring(RecurringDeposit $deposit, CarbonImmutable $today, array &$in, array &$out): void
    {
        $amount = (float) $deposit->installment_amount;
        $left = max(0, $deposit->total_installments - $deposit->paid_installments);
        for ($number = $deposit->paid_installments; $number < $deposit->total_installments; $number++) {
            $in[$this->band(RecurringDeposit::dueOn(Carbon::parse($deposit->start_date), $number, $deposit->installment_frequency), $today)] += $amount;
        }
        // Interest on what is paid in already; what is still to come earns a little more.
        $out[$this->band($deposit->maturity_date, $today)] += (float) $deposit->balance + $left * $amount + $deposit->interestEarnedBy(Carbon::parse($deposit->maturity_date));
    }

    /** Something that should have happened already counts as now. */
    private function band(\DateTimeInterface $date, CarbonImmutable $today): string
    {
        foreach (self::BANDS as $band => $months) {
            if ($months === null || $date <= $today->addMonthsNoOverflow($months)) {
                return $band;
            }
        }

        return 'later';
    }

    private function atHand(): float
    {
        return (float) JournalEntryLine::query()->toBase()->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')->join('coas', 'coas.id', '=', 'journal_entry_lines.coa_id')
            ->whereIn('coas.id', Coa::whereIn('code', ['1000', '1100', '1200', '1300', '1400'])->pluck('id'))->where('journal_entries.status', 'Posted')->sum(DB::raw('journal_entry_lines.debit - journal_entry_lines.credit'));
    }

    /** @return array<string, float> */
    private function empty(): array
    {
        return array_fill_keys(array_keys(self::BANDS), 0.0);
    }

    /**
     * @param  array<string, array<string, float>>  $rows
     * @return array<string, float>
     */
    private function totals(array $rows): array
    {
        return collect(self::BANDS)->map(fn ($months, string $band) => round(array_sum(array_column($rows, $band)), 2))->all();
    }

    /**
     * @param  array<string, array<string, float>>  $rows
     * @return array<string, array<string, float>> Without the rows that hold nothing.
     */
    private function used(array $rows): array
    {
        return array_filter($rows, fn (array $row) => array_sum($row) != 0);
    }
}
