<?php

namespace App\Services;

use App\Models\Coa;
use App\Models\InstitutionSetting;
use App\Models\JournalEntryLine;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\RepaymentSchedule;
use App\Support\ChartOfAccounts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Interest counted as it is earned, day by day, instead of when it is paid (periodic accrual).
 *
 * Payments are still booked straight to income. This only brings two accounts, interest earned but
 * not received and interest received before it was earned, to what the loans say today and moves the
 * difference to income. A reversed payment, a new schedule or a write-off is therefore put right by the next run.
 */
class InterestEarned
{
    public const SETTING = 'interest_income';

    public const JOURNAL = 'interest_accrual';

    public function __construct(private readonly JournalPoster $journals) {}

    public static function isOn(int $institutionId): bool
    {
        return InstitutionSetting::getValue($institutionId, self::SETTING) === 'earned';
    }

    /**
     * Interest of each running loan. A loan that stopped earning is in suspense: its unpaid interest is shown but not counted.
     *
     * @return Collection<int, array{loan: Loan, account: ?int, due: float, advance: float, suspended: float}>
     */
    public function loans(int $institutionId, ?CarbonImmutable $date = null): Collection
    {
        $date = ($date ?? CarbonImmutable::today())->startOfDay();
        $accounts = LoanProduct::withoutGlobalScopes()->where('institution_id', $institutionId)->pluck('coa_interest_income', 'id');

        return Loan::withoutGlobalScopes()->where('institution_id', $institutionId)->whereIn('status', ['Disbursed', 'Active'])->whereDate('disbursement_date', '<=', $date)
            ->with(['schedules' => fn ($query) => $query->withoutGlobalScopes(), 'client' => fn ($query) => $query->withoutGlobalScopes()])->get()
            ->map(function (Loan $loan) use ($date, $accounts): array {
                $open = round($loan->schedules->sum(fn (RepaymentSchedule $schedule) => $schedule->interestEarnedBy($loan->frozen_on ? $date->toMutable()->min($loan->frozen_on) : $date->toMutable()) - (float) $schedule->paid_interest), 2);
                // What a lending partner earns is not our income.
                $open = round($open - $loan->partnerInterest($open), 2);

                return [
                    'loan' => $loan, 'account' => $accounts[$loan->product_id] ?? null,
                    'due' => $loan->is_non_accrual ? 0.0 : max(0.0, $open), 'advance' => max(0.0, -$open), 'suspended' => $loan->is_non_accrual ? max(0.0, $open) : 0.0,
                ];
            })->filter(fn (array $row) => $row['due'] + $row['advance'] + $row['suspended'] > 0)->values();
    }

    /** Brings the books to what the loans say. Returns the change in income. */
    public function post(int $institutionId, CarbonImmutable $date, ?int $userId = null): float
    {
        ChartOfAccounts::ensureFor($institutionId);

        return DB::transaction(function () use ($institutionId, $date, $userId): float {
            // Two runs at once would both post the same difference.
            InstitutionSetting::where('institution_id', $institutionId)->where('setting_key', self::SETTING)->lockForUpdate()->first();
            $standard = Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->where('code', JournalPoster::INTEREST_INCOME)->value('id');
            $own = Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->pluck('id')->flip();
            $key = fn (?int $branch, ?int $account): string => ($branch ?? 0).'|'.($account !== null && $own->has($account) ? $account : $standard);

            $wanted = (self::isOn($institutionId) ? $this->loans($institutionId, $date) : collect())
                ->groupBy(fn (array $row) => $key($row['loan']->branch_id, $row['account'] === null ? null : (int) $row['account']))
                ->map(fn (Collection $rows) => ['due' => $rows->sum('due'), 'advance' => $rows->sum('advance')]);
            $held = $this->held($institutionId);

            $income = 0.0;
            foreach ($wanted->keys()->merge($held->keys())->unique() as $where) {
                [$branch, $account] = array_map('intval', explode('|', $where));
                $due = round(($wanted[$where]['due'] ?? 0) - ($held[$where]['due'] ?? 0), 2);
                $advance = round(($wanted[$where]['advance'] ?? 0) - ($held[$where]['advance'] ?? 0), 2);
                if ($this->journals->post($this->journals->interestEarned($institutionId, $branch ?: null, $account, $due, $advance, $date->toDateString(), $userId), again: true)) {
                    $income += $due - $advance;
                }
            }

            return round($income, 2);
        });
    }

    /** @return Collection<string, array{due: float, advance: float}> What the books hold now, by branch and income account. */
    private function held(int $institutionId): Collection
    {
        return JournalEntryLine::withoutGlobalScopes()->toBase()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')->join('coas', 'coas.id', '=', 'journal_entry_lines.coa_id')
            ->where('journal_entries.institution_id', $institutionId)->where('journal_entries.reference_type', self::JOURNAL)->where('journal_entries.status', 'Posted')
            ->whereIn('coas.code', [JournalPoster::INTEREST_DUE, JournalPoster::INTEREST_IN_ADVANCE])
            ->groupBy('journal_entries.branch_id', 'journal_entries.reference_id', 'coas.code')
            ->selectRaw('journal_entries.branch_id, journal_entries.reference_id, coas.code, SUM(journal_entry_lines.debit - journal_entry_lines.credit) as amount')->get()
            ->groupBy(fn ($row) => ($row->branch_id ?? 0).'|'.$row->reference_id)
            ->map(fn (Collection $rows) => [
                'due' => (float) $rows->where('code', JournalPoster::INTEREST_DUE)->sum('amount'), 'advance' => -(float) $rows->where('code', JournalPoster::INTEREST_IN_ADVANCE)->sum('amount'),
            ]);
    }
}
