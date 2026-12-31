<?php

namespace App\Services;

use App\Models\Coa;
use App\Models\FixedDeposit;
use App\Models\InstitutionSetting;
use App\Models\JournalEntryLine;
use App\Models\RecurringDeposit;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Support\ChartOfAccounts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Interest savers have earned and not been given yet, counted as a cost day by day.
 *
 * Interest that is given is booked straight to the cost. This only brings the account of what is owed to what
 * savings and deposits say today, and moves the difference, so a reversal or a new rate is put right by the next run.
 */
class InterestOwed
{
    public const SETTING = 'interest_cost';

    public const JOURNAL = 'savings_accrual';

    public function __construct(private readonly JournalPoster $journals, private readonly SavingsService $savings) {}

    public static function isOn(int $institutionId): bool
    {
        return InstitutionSetting::getValue($institutionId, self::SETTING) === 'earned';
    }

    /** @return Collection<int, array{kind: string, branch: ?int, account: ?int, amount: float}> What is owed up to the end of a day, by branch and cost account. */
    public function rows(int $institutionId, CarbonImmutable $date): Collection
    {
        $rows = collect();
        $day = $date->toMutable();
        foreach (SavingsProduct::withoutGlobalScopes()->where('institution_id', $institutionId)->where('type', 'savings')->get() as $product) {
            $from = $this->savings->postedUntil($product)?->addDay();
            foreach (SavingsAccount::withoutGlobalScopes()->where('product_id', $product->id)->where('status', 'Active')->lazyById(200) as $account) {
                $opened = ($account->opened_at ?? $account->created_at)->toImmutable()->startOfDay();
                $first = $from ? $from->max($opened) : $opened;
                if ($first->lte($date) && ($amount = $this->savings->interestEarned($account, $product, $first, $date)) > 0) {
                    $rows->push(['kind' => 'savings', 'branch' => $account->branch_id, 'account' => $product->coa_interest_expense, 'amount' => $amount]);
                }
            }
        }
        foreach (FixedDeposit::withoutGlobalScopes()->where('institution_id', $institutionId)->whereIn('status', ['Active', 'Matured'])->lazyById(200) as $deposit) {
            $rows->push(['kind' => 'fixed', 'branch' => $deposit->branch_id, 'account' => null, 'amount' => round($deposit->interestEarnedBy($day) - (float) $deposit->interest_paid_out, 2)]);
        }
        foreach (RecurringDeposit::withoutGlobalScopes()->where('institution_id', $institutionId)->whereIn('status', ['Active', 'Matured'])->with('installments')->lazyById(200) as $deposit) {
            $rows->push(['kind' => 'recurring', 'branch' => $deposit->branch_id, 'account' => null, 'amount' => $deposit->interestEarnedBy($day)]);
        }

        return $rows->filter(fn (array $row) => $row['amount'] > 0)->values();
    }

    /** Brings the books to what savings and deposits say. Returns the change in cost. */
    public function post(int $institutionId, CarbonImmutable $date, ?int $userId = null): float
    {
        ChartOfAccounts::ensureFor($institutionId);

        return DB::transaction(function () use ($institutionId, $date, $userId): float {
            // Two runs at once would both post the same difference.
            InstitutionSetting::where('institution_id', $institutionId)->where('setting_key', self::SETTING)->lockForUpdate()->first();
            $own = Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->pluck('id')->flip();
            $standard = Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->where('code', JournalPoster::INTEREST_ON_DEPOSITS)->value('id');
            $wanted = (self::isOn($institutionId) ? $this->rows($institutionId, $date) : collect())
                ->groupBy(fn (array $row) => ($row['branch'] ?? 0).'|'.($row['account'] && $own->has($row['account']) ? $row['account'] : $standard))->map(fn (Collection $rows) => (float) $rows->sum('amount'));
            $held = $this->held($institutionId);
            $cost = 0.0;
            foreach ($wanted->keys()->merge($held->keys())->unique() as $where) {
                [$branch, $account] = array_map('intval', explode('|', $where));
                $change = round(($wanted[$where] ?? 0) - ($held[$where] ?? 0), 2);
                if ($this->journals->post($this->journals->interestOwed($institutionId, $branch ?: null, $account, $change, $date->toDateString(), $userId), again: true)) {
                    $cost += $change;
                }
            }

            return round($cost, 2);
        });
    }

    /** @return Collection<string, float> What the books hold now, by branch and cost account. */
    public function held(int $institutionId): Collection
    {
        return JournalEntryLine::withoutGlobalScopes()->toBase()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')->join('coas', 'coas.id', '=', 'journal_entry_lines.coa_id')
            ->where('journal_entries.institution_id', $institutionId)->where('journal_entries.reference_type', self::JOURNAL)->where('journal_entries.status', 'Posted')->where('coas.code', JournalPoster::ACCRUED_INTEREST)
            ->groupBy('journal_entries.branch_id', 'journal_entries.reference_id')->selectRaw('journal_entries.branch_id, journal_entries.reference_id, SUM(journal_entry_lines.credit - journal_entry_lines.debit) as amount')->get()
            ->mapWithKeys(fn ($row) => [($row->branch_id ?? 0).'|'.$row->reference_id => (float) $row->amount]);
    }
}
