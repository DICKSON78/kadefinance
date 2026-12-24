<?php

namespace App\Console\Commands;

use App\Exceptions\ClosedPeriodException;
use App\Models\FixedDeposit;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\SystemSetting;
use App\Services\Alerts;
use App\Services\JournalPoster;
use App\Support\Provisioning;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Daily portfolio maintenance aligned to BOT supervision expectations:
 *  - Recalculates days past due (PAR) per loan and writes BOT classification.
 *  - Moves loans past the NPL threshold to non-accrual (interest no longer
 *    recognized as income, matching NDTMP/SACCOS regs on interest suspension).
 *  - Flags dormant loan accounts (no repayment within the dormant window).
 *  - Flags dormant savings accounts (no activity within the dormant window).
 *  - Marks matured fixed deposits, or rolls them over with their interest.
 */
class ProcessPortfolioMaintenance extends Command
{
    protected $signature = 'portfolio:maintenance {--as-of= : Process as of this date (YYYY-MM-DD), default today}';

    protected $description = 'Recalculate PAR/classification, apply non-accrual and mark dormant accounts';

    public function handle(): int
    {
        $asOf = $this->option('as-of') ? Carbon::parse($this->option('as-of'))->startOfDay() : now()->startOfDay();
        // Un-scope to inspect across the whole DB; loan validity is tied to
        // schedule rows which are themselves tenant-isolated.
        $this->reclassifyLoans($asOf);
        $this->flagDormantLoans($asOf);
        $this->flagDormantSavings($asOf);
        $this->matureDeposits($asOf);

        $this->info("Portfolio maintenance complete (as of {$asOf->toDateString()}).");

        return self::SUCCESS;
    }

    protected function matureDeposits(Carbon $asOf): void
    {
        $matured = FixedDeposit::withoutGlobalScopes()
            ->where('status', 'Active')
            ->whereDate('maturity_date', '<=', $asOf->toDateString())
            ->pluck('id');

        foreach ($matured as $id) {
            try {
                DB::transaction(function () use ($id) {
                    $deposit = FixedDeposit::withoutGlobalScopes()->whereKey($id)->lockForUpdate()->firstOrFail();

                    if ($deposit->status === 'Active') {
                        $deposit->auto_renewal ? $this->renewDeposit($deposit) : $deposit->update(['status' => 'Matured']);
                    }
                });
            } catch (ClosedPeriodException $e) {
                $this->warn("Fixed deposit #{$id} was not renewed: {$e->getMessage()}");
            }
        }
    }

    /** The same terms start again on the maturity date, with the interest added to the principal. */
    protected function renewDeposit(FixedDeposit $deposit): void
    {
        $interest = $deposit->interestEarnedBy($deposit->maturity_date);
        $deposit->update(['status' => 'Renewed', 'closed_date' => $deposit->maturity_date->toDateString(), 'interest_paid' => $interest]);

        $renewal = $deposit->replicate(['closed_date', 'interest_paid', 'early_close_penalty']);
        $renewal->fill([
            'deposit_no' => 'FD-'.str_pad((string) (FixedDeposit::withoutGlobalScopes()->max('id') + 1), 5, '0', STR_PAD_LEFT),
            'principal_amount' => $deposit->principal_amount + $interest,
            'start_date' => $deposit->maturity_date->toDateString(),
            'maturity_date' => $deposit->maturity_date->copy()->addDays($deposit->tenor_days)->toDateString(),
            'status' => 'Active',
            'renewed_from_id' => $deposit->id,
        ]);
        $renewal->expected_interest = $renewal->interestEarnedBy($renewal->maturity_date);
        $renewal->maturity_amount = $renewal->principal_amount + $renewal->expected_interest;
        $renewal->save();

        $journals = app(JournalPoster::class);
        $journals->post($journals->fixedDepositRenewed($deposit));
    }

    protected function reclassifyLoans(Carbon $asOf): void
    {
        $nplThreshold = (int) (SystemSetting::getValue('npl_threshold_days') ?? 90);
        $loans = Loan::withoutGlobalScopes()
            ->whereIn('status', ['Disbursed', 'Active'])
            ->get();
        $newlyLate = [];

        foreach ($loans as $loan) {
            $days = $loan->daysOverdue();
            if ($days > 0 && ! $loan->days_overdue) {
                $newlyLate[] = $loan->institution_id;
            }
            [$classification] = Provisioning::classify($days, $loan->institution?->mfi_tier);

            if ($loan->is_restructured && ! $this->restructuredWatchPeriodComplete($loan)) {
                $classification = $this->maxClassification($classification, 'Substandard');
            }

            $nowNonAccrual = $days >= $nplThreshold;
            $wasNonAccrual = (bool) $loan->is_non_accrual;

            if ($nowNonAccrual && ! $wasNonAccrual) {
                $loan->non_accrual_date = $asOf->toDateString();
            }

            $monthsInAccrual = $wasNonAccrual
                ? now()->diffInMonths($loan->non_accrual_date)
                : 0;

            $loan->update([
                'days_overdue' => $days,
                'classification' => $classification,
                'is_non_accrual' => $nowNonAccrual,
                'non_accrual_date' => $loan->non_accrual_date,
                'suspense_months' => $monthsInAccrual,
            ]);
        }

        foreach (array_count_values(array_filter($newlyLate)) as $institutionId => $count) {
            app(Alerts::class)->loansFellLate($institutionId, $count);
        }
    }

    protected function flagDormantLoans(Carbon $asOf): void
    {
        $dormantWindow = (int) (SystemSetting::getValue('loan_dormant_days') ?? 90);
        $threshold = $asOf->copy()->subDays($dormantWindow);

        $loanIds = LoanRepayment::withoutGlobalScopes()->whereNull('reversed_at')->get()
            ->groupBy('loan_id')
            ->map(fn ($rows) => $rows->max('payment_date'))
            ->filter(fn ($lastPayment) => $lastPayment < $threshold->toDateString())
            ->keys();

        Loan::withoutGlobalScopes()
            ->whereIn('status', ['Disbursed', 'Active'])
            ->whereIn('id', $loanIds)
            ->get()
            ->each(function (Loan $loan) use ($asOf) {
                $loan->update(['is_dormant' => true, 'dormant_date' => $loan->dormant_date ?? $asOf->toDateString()]);
            });
    }

    protected function flagDormantSavings(Carbon $asOf): void
    {
        $dormantWindow = (int) (SystemSetting::getValue('dormant_days') ?? 90);
        $threshold = $asOf->copy()->subDays($dormantWindow);

        $recentAccountIds = SavingsTransaction::withoutGlobalScopes()
            ->where('created_at', '>=', $threshold->toDateTimeString())
            ->pluck('savings_account_id');

        $dormant = SavingsAccount::withoutGlobalScopes()
            ->whereDoesntHave('transactions', function ($q) use ($threshold) {
                $q->withOutGlobalScopes()->where('created_at', '>=', $threshold->toDateTimeString());
            })
            ->get();

        foreach ($dormant as $account) {
            $account->update([
                'is_dormant' => true,
                'dormant_date' => $account->dormant_date ?? $asOf->toDateString(),
            ]);
        }

        foreach ($recentAccountIds as $id) {
            SavingsAccount::withoutGlobalScopes()->whereKey($id)->update([
                'is_dormant' => false,
                'dormant_date' => null,
            ]);
        }
    }

    /**
     * A restructured loan should stay at least Substandard until 4 consecutive
     * full installments are paid (BOT NDTMP Regulation 44 / SACCOS Reg 40).
     */
    protected function restructuredWatchPeriodComplete(Loan $loan): bool
    {
        $consecutive = 0;

        $schedule = $loan->schedules()
            ->orderBy('due_date')
            ->get()
            // Installments created by the restructure start on the day it was approved.
            ->filter(fn ($row) => ! $loan->restructured_at || ($row->start_date ?? $row->due_date)?->greaterThanOrEqualTo($loan->restructured_at))
            ->values();

        foreach ($schedule as $row) {
            if ($row->isFullyPaid()) {
                $consecutive++;
                if ($consecutive >= 4) {
                    return true;
                }
            } else {
                break;
            }
        }

        return false;
    }

    protected function maxClassification(string $current, string $minimum): string
    {
        $order = ['Current' => 0, 'Especially Mentioned' => 1, 'Substandard' => 2, 'Doubtful' => 3, 'Loss' => 4];
        $cur = $order[$current] ?? 0;
        $min = $order[$minimum] ?? 0;

        return $cur >= $min ? $current : $minimum;
    }
}
