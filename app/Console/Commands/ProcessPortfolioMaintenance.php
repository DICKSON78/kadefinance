<?php

namespace App\Console\Commands;

use App\Exceptions\ClosedPeriodException;
use App\Models\Charge;
use App\Models\ChargeApplication;
use App\Models\CollectionCase;
use App\Models\FixedDeposit;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\LoanTransfer;
use App\Models\NightlyRun;
use App\Models\PartnerClaim;
use App\Models\RecurringDeposit;
use App\Models\RecurringDepositInstallment;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\StandingOrder;
use App\Models\SystemSetting;
use App\Services\Alerts;
use App\Services\BaseRates;
use App\Services\CollateralCover;
use App\Services\CollectionCases;
use App\Services\InterestEarned;
use App\Services\InterestOwed;
use App\Services\LoanClasses;
use App\Services\LoanTransfers;
use App\Services\LossCover;
use App\Services\Overdrafts;
use App\Services\SalesLoans;
use App\Services\SavingsCharges;
use App\Services\SavingsFees;
use App\Services\SavingsNotices;
use App\Services\SavingsRates;
use App\Services\SavingsService;
use App\Services\SavingsStatements;
use App\Services\StandingOrders;
use App\Services\TermDeposits;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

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
        // Before lateness is counted, so an installment paid by itself is not late.
        $this->step('Standing orders', $asOf, app(StandingOrders::class)->due($asOf), fn (StandingOrder $order) => app(StandingOrders::class)->run($order, $asOf));
        $this->followBaseRates($asOf);
        $this->reclassifyLoans($asOf);
        $this->followLateLoans($asOf);
        $this->checkCollateral($asOf);
        // Last night's payments are already on the loan, so the price is right. A price is of the day itself, never of a past one.
        $this->step('Loans sold and bought back', $asOf, app(LoanTransfers::class)->due($asOf->min(today()))->lazyById(200), fn (LoanTransfer $transfer) => app(LoanTransfers::class)->carryOut($transfer));
        $this->step('Loss cover of partners', $asOf, PartnerClaim::withoutGlobalScopes()->whereIn('status', [PartnerClaim::HELD, PartnerClaim::USED])->lazyById(200), fn (PartnerClaim $claim) => app(LossCover::class)->follow($claim, $asOf));
        $this->step('Loans repaid from sales', $asOf, Loan::withoutGlobalScopes()->whereIn('status', ['Disbursed', 'Active'])->where('sales_share', '>', 0)->lazyById(200), function (Loan $loan) use ($asOf): void {
            foreach (app(SalesLoans::class)->check($loan, $asOf) as $check) {
                app(Alerts::class)->salesShort($check);
            }
        });
        $this->step('Sleeping loans', $asOf, [$asOf], fn () => $this->flagDormantLoans($asOf));
        $this->step('Sleeping savings accounts', $asOf, [$asOf], fn () => $this->flagDormantSavings($asOf));
        $this->step('New savings rates', $asOf, [$asOf], fn () => app(SavingsRates::class)->refresh(CarbonImmutable::parse($asOf)));
        $this->step('New savings fees', $asOf, [$asOf], fn () => app(SavingsFees::class)->refresh(CarbonImmutable::parse($asOf)));
        $this->savingsInterest($asOf);
        $this->savingsCharges($asOf);
        $this->unclaimedSavings($asOf);
        $this->matureDeposits($asOf);
        $this->step('Accounts below zero', $asOf, SavingsProduct::withoutGlobalScopes()->where('overdraft_max', '>', 0)->distinct()->pluck('institution_id'), fn (int $id) => app(Overdrafts::class)->post($id, $asOf));
        $this->tellDepositors($asOf);
        $statements = app(SavingsStatements::class);
        $due = $statements->due(CarbonImmutable::parse($asOf));
        $this->step('Monthly statements', $asOf, is_array($due) ? $due : $due->lazyById(200), fn (SavingsAccount $account) => $statements->queue($account, CarbonImmutable::parse($asOf)));
        $this->countInterest($asOf);

        $this->info("Portfolio maintenance complete (as of {$asOf->toDateString()}).");

        return self::SUCCESS;
    }

    /**
     * Each record is done on its own: one that fails is noted and reported, and the rest go on.
     *
     * @param  iterable<mixed>  $items
     */
    protected function step(string $name, Carbon $asOf, iterable $items, callable $work): void
    {
        $done = 0;
        $problems = [];
        foreach ($items as $item) {
            try {
                $work($item);
                $done++;
            } catch (Throwable $e) {
                $which = $item instanceof Model ? class_basename($item).' #'.$item->getKey() : (is_scalar($item) ? '#'.$item : $name);
                $problems[] = $which.': '.Str::limit($e->getMessage(), 200);
                $this->warn($which.': '.$e->getMessage());
                // Closed books are the institution's own choice, not a fault.
                $e instanceof ClosedPeriodException || report($e);
            }
        }
        NightlyRun::create(['ran_for' => $asOf, 'step' => $name, 'done' => $done, 'failed' => count($problems), 'problems' => implode("\n", array_slice($problems, 0, 50)) ?: null]);
    }

    /** Runs after midnight, so the last whole day is counted. A night that was missed is made up by the next one. */
    protected function countInterest(Carbon $asOf): void
    {
        $institutions = InstitutionSetting::where('setting_key', InterestEarned::SETTING)->where('setting_value', 'earned')->pluck('institution_id');
        $this->step('Interest earned', $asOf, $institutions, fn (int $id) => app(InterestEarned::class)->post($id, CarbonImmutable::parse($asOf)->subDay()));
        $savers = InstitutionSetting::where('setting_key', InterestOwed::SETTING)->where('setting_value', 'earned')->pluck('institution_id');
        $this->step('Interest owed to savers', $asOf, $savers, fn (int $id) => app(InterestOwed::class)->post($id, CarbonImmutable::parse($asOf)->subDay()));
    }

    /** Contributions that did not come, and deposits that end within the week. */
    protected function tellDepositors(Carbon $asOf): void
    {
        $notices = app(SavingsNotices::class);
        $missed = RecurringDepositInstallment::where('status', 'Pending')->whereNull('told_on')->whereDate('due_date', '<', $asOf)->whereHas('recurringDeposit', fn (Builder $query) => $query->withoutGlobalScopes()->where('status', 'Active'))->with(['recurringDeposit' => fn ($query) => $query->withoutGlobalScopes()]);
        $this->step('Contributions that did not come', $asOf, $missed->lazyById(200), function (RecurringDepositInstallment $installment) use ($notices, $asOf): void {
            if ($installment->due_date->copy()->addDays((int) $installment->recurringDeposit->grace_days)->lt($asOf)) {
                $notices->missed($installment);
            }
        });
        foreach ([FixedDeposit::class, RecurringDeposit::class] as $kind) {
            $ending = $kind::withoutGlobalScopes()->where('status', 'Active')->whereNull('told_on')->whereDate('maturity_date', '>', $asOf)->whereDate('maturity_date', '<=', $asOf->copy()->addDays(SavingsNotices::BEFORE_END));
            $this->step('Deposits that end soon', $asOf, $ending->lazyById(200), fn (FixedDeposit|RecurringDeposit $deposit) => $notices->endsSoon($deposit));
        }
    }

    /** A case opens with the first missed day, and closes when nothing is late. */
    protected function followLateLoans(Carbon $asOf): void
    {
        $loans = Loan::withoutGlobalScopes()->where(fn (Builder $query) => $query->where(fn (Builder $late) => $late->whereIn('status', ['Disbursed', 'Active'])->where('days_overdue', '>', 0))
            ->orWhereIn('id', CollectionCase::withoutGlobalScopes()->whereNull('closed_on')->select('loan_id')));
        $this->step('Cases of late loans', $asOf, $loans->lazyById(200), fn (Loan $loan) => app(CollectionCases::class)->look($loan, $asOf));
    }

    /** Prices move and values grow old, so what covered a loan yesterday may not today. */
    protected function checkCollateral(Carbon $asOf): void
    {
        $loans = Loan::withoutGlobalScopes()->whereIn('status', ['Disbursed', 'Active'])->where('min_cover', '>', 0)->lazyById(200);
        $short = [];
        $this->step('Collateral cover', $asOf, $loans, function (Loan $loan) use ($asOf, &$short): void {
            if (app(CollateralCover::class)->look($loan, $asOf)) {
                $short[] = $loan->institution_id;
            }
        });
        foreach (array_count_values($short) as $institutionId => $count) {
            app(Alerts::class)->collateralShort($institutionId, $count);
        }
    }

    protected function matureDeposits(Carbon $asOf): void
    {
        $deposits = app(TermDeposits::class);
        $this->step('Interest of deposits on the way', $asOf, FixedDeposit::withoutGlobalScopes()->where('status', 'Active')->where('interest_every', '!=', 'end')->lazyById(200), fn (FixedDeposit $deposit) => $deposits->payInterest($deposit, $asOf));
        $this->step('Contributions from savings', $asOf, RecurringDeposit::withoutGlobalScopes()->where('status', 'Active')->where('auto_pay', true)->lazyById(200), fn (RecurringDeposit $deposit) => $deposits->collect($deposit, $asOf));

        $this->step('Fixed deposits that matured', $asOf, FixedDeposit::withoutGlobalScopes()->where('status', 'Active')->whereDate('maturity_date', '<=', $asOf)->lazyById(200), fn (FixedDeposit $deposit) => $deposits->mature($deposit));
        $this->step('Recurring deposits that matured', $asOf, RecurringDeposit::withoutGlobalScopes()->where('status', 'Active')->whereDate('maturity_date', '<=', $asOf)->lazyById(200), fn (RecurringDeposit $deposit) => $deposits->matureRecurring($deposit));
    }

    protected function followBaseRates(Carbon $asOf): void
    {
        $rates = app(BaseRates::class);
        $this->step('Rates of products', $asOf, [$asOf], fn () => $rates->refreshProducts($asOf));
        $this->step('New interest rates', $asOf, $rates->followers(), fn (Loan $loan) => $rates->reprice($loan, $asOf));
    }

    /** Interest of a month, quarter or year that ended yesterday. */
    protected function savingsInterest(Carbon $asOf): void
    {
        $savings = app(SavingsService::class);
        $lastDay = CarbonImmutable::parse($asOf)->subDay();
        $this->step('Interest on savings', $asOf, $savings->interestDue($lastDay), function (SavingsProduct $product) use ($savings, $lastDay): void {
            $result = $savings->postInterest($product, $lastDay, null, (int) $product->created_by);
            if ($result['errors']) {
                throw new \RuntimeException(implode(' ', $result['errors']));
            }
        });
    }

    protected function savingsCharges(Carbon $asOf): void
    {
        $charges = app(SavingsCharges::class);
        $this->step('Savings charges of the period', $asOf, $charges->repeating(), fn (Charge $charge) => $charges->fallDue($charge, $asOf));
        $owing = ChargeApplication::withoutGlobalScopes()->where('reference_type', 'savings_account')->where('status', ChargeApplication::DUE)->distinct()->pluck('reference_id');
        $this->step('Savings charges collected', $asOf, SavingsAccount::withoutGlobalScopes()->whereKey($owing)->where('is_dormant', false)->lazyById(200), fn (SavingsAccount $account) => $charges->collect($account, (int) $account->created_by));
    }

    protected function unclaimedSavings(Carbon $asOf): void
    {
        foreach (SavingsProduct::withoutGlobalScopes()->where('unclaimed_days', '>', 0)->get() as $product) {
            $accounts = SavingsAccount::withoutGlobalScopes()->untouchedSince($asOf->copy()->subDays($product->unclaimed_days))->where('product_id', $product->id)->where('balance', '>', 0);
            $this->step('Savings nobody claimed', $asOf, $accounts->lazyById(200), fn (SavingsAccount $account) => app(SavingsService::class)->makeUnclaimed($account, $asOf->toDateString(), (int) $account->created_by));
        }
    }

    protected function reclassifyLoans(Carbon $asOf): void
    {
        $nplThreshold = (int) (SystemSetting::getValue('npl_threshold_days') ?? 90);
        $loans = Loan::withoutGlobalScopes()
            ->whereIn('status', ['Disbursed', 'Active'])
            ->lazyById(200);
        $newlyLate = [];
        $classes = app(LoanClasses::class);

        $this->step('Days late and classification', $asOf, $loans, function (Loan $loan) use ($asOf, $nplThreshold, $classes, &$newlyLate): void {
            $days = $loan->daysOverdue($asOf);
            if ($days > 0 && ! $loan->days_overdue) {
                $newlyLate[] = $loan->institution_id;
            }
            $found = $classes->of($loan, $days, $asOf);
            $loan->classReason = $found['reason'];
            $loan->classedOn = $asOf->toDateString();

            $nowNonAccrual = $days >= $nplThreshold;
            $wasNonAccrual = (bool) $loan->is_non_accrual;

            if ($nowNonAccrual && ! $wasNonAccrual) {
                $loan->non_accrual_date = $asOf->toDateString();
            }

            $monthsInAccrual = $wasNonAccrual
                ? (int) $loan->non_accrual_date?->diffInMonths($asOf)
                : 0;

            $loan->update([
                'days_overdue' => $days,
                'classification' => $found['class'],
                'is_non_accrual' => $nowNonAccrual,
                'non_accrual_date' => $loan->non_accrual_date,
                'suspense_months' => $monthsInAccrual,
            ]);
        });

        foreach (array_count_values(array_filter($newlyLate)) as $institutionId => $count) {
            app(Alerts::class)->loansFellLate($institutionId, $count);
        }
    }

    protected function flagDormantLoans(Carbon $asOf): void
    {
        $dormantWindow = (int) (SystemSetting::getValue('loan_dormant_days') ?? 90);
        $threshold = $asOf->copy()->subDays($dormantWindow);

        $loanIds = LoanRepayment::withoutGlobalScopes()->whereNull('reversed_at')->toBase()
            ->groupBy('loan_id')->selectRaw('loan_id, MAX(payment_date) as last')->pluck('last', 'loan_id')
            ->filter(fn ($lastPayment) => $lastPayment < $threshold->toDateString())
            ->keys();

        // The client pays again.
        Loan::withoutGlobalScopes()->where('is_dormant', true)->whereNotIn('id', $loanIds)->update(['is_dormant' => false, 'dormant_date' => null]);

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
        $own = SavingsProduct::withoutGlobalScopes()->where('dormant_days', '>', 0)->pluck('dormant_days', 'id');
        $this->markSleeping($asOf, (int) (SystemSetting::getValue('dormant_days') ?? SavingsAccount::DORMANT_DAYS), fn (Builder $query) => $query->where(fn (Builder $any) => $any->whereNull('product_id')->orWhereNotIn('product_id', $own->keys())));
        foreach ($own as $product => $days) {
            $this->markSleeping($asOf, (int) $days, fn (Builder $query) => $query->where('product_id', $product));
        }

        // Inactive after five months. Accounts that were already long silent when this began are marked without a message.
        $since = $asOf->copy()->subMonthsNoOverflow(SavingsAccount::INACTIVE_MONTHS);
        $longSilent = SavingsAccount::withoutGlobalScopes()->untouchedSince($since->copy()->subMonth())->pluck('id')->flip();
        foreach (SavingsAccount::withoutGlobalScopes()->untouchedSince($since)->whereNull('inactive_since')->lazyById(200) as $account) {
            $longSilent->has($account->id) ? $account->update(['inactive_since' => $asOf->toDateString()]) : app(SavingsNotices::class)->nowInactive($account, $asOf);
        }
    }

    /** @param  \Closure(Builder<SavingsAccount>): mixed  $which */
    private function markSleeping(Carbon $asOf, int $days, \Closure $which): void
    {
        $threshold = $asOf->copy()->subDays($days);
        SavingsAccount::withoutGlobalScopes()->tap($which)->untouchedSince($threshold)->where('is_dormant', false)->lazyById(200)->each(function (SavingsAccount $account) use ($asOf): void {
            $account->update(['is_dormant' => true, 'dormant_date' => $asOf->toDateString()]);
            app(SavingsNotices::class)->nowDormant($account);
        });

        // The client came back (a movement wakes the account at once; this also covers older records).
        SavingsAccount::withoutGlobalScopes()->tap($which)->where('is_dormant', true)
            ->whereNotIn('id', SavingsAccount::withoutGlobalScopes()->tap($which)->untouchedSince($threshold)->pluck('id'))
            ->update(['is_dormant' => false, 'dormant_date' => null]);
    }
}
