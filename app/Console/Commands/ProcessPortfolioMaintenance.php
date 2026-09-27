<?php

namespace App\Console\Commands;

use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\SystemSetting;
use App\Support\Provisioning;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Daily portfolio maintenance aligned to BOT supervision expectations:
 *  - Recalculates days past due (PAR) per loan and writes BOT classification.
 *  - Moves loans past the NPL threshold to non-accrual (interest no longer
 *    recognized as income, matching NDTMP/SACCOS regs on interest suspension).
 *  - Flags dormant loan accounts (no repayment within the dormant window).
 *  - Flags dormant savings accounts (no activity within the dormant window).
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

        $this->info("Portfolio maintenance complete (as of {$asOf->toDateString()}).");
        return self::SUCCESS;
    }

    protected function reclassifyLoans(Carbon $asOf): void
    {
        $nplThreshold = (int) (SystemSetting::getValue('npl_threshold_days') ?? 90);
        $loans = Loan::withoutGlobalScopes()
            ->whereIn('status', ['Disbursed', 'Active'])
            ->get();

        foreach ($loans as $loan) {
            $days = $loan->daysOverdue();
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
    }

    protected function flagDormantLoans(Carbon $asOf): void
    {
        $dormantWindow = (int) (SystemSetting::getValue('loan_dormant_days') ?? 90);
        $threshold = $asOf->copy()->subDays($dormantWindow);

        $loanIds = LoanRepayment::withoutGlobalScopes()->get()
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
            ->filter(fn ($row) => ! $loan->restructured_at || $row->due_date?->greaterThanOrEqualTo($loan->restructured_at))
            ->values();

        foreach ($schedule as $row) {
            if ((float) $row->paid_total >= (float) $row->total) {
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