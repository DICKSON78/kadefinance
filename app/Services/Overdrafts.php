<?php

namespace App\Services;

use App\Models\Coa;
use App\Models\JournalEntryLine;
use App\Models\SavingsAccount;
use App\Support\ChartOfAccounts;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Accounts below zero are money lent out, not money owed to savers. Movements are booked to savings as they
 * come; this moves the total below zero to its own asset account, and back when it falls, by the difference.
 */
class Overdrafts
{
    public const JOURNAL = 'savings_overdrafts';

    public function __construct(private readonly JournalPoster $journals) {}

    public function post(int $institutionId, CarbonInterface $date): void
    {
        ChartOfAccounts::ensureFor($institutionId);
        DB::transaction(function () use ($institutionId, $date): void {
            $standard = (int) Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->where('code', JournalPoster::CLIENT_SAVINGS)->value('id');
            $own = Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->pluck('id')->flip();
            $wanted = SavingsAccount::withoutGlobalScopes()->toBase()->join('savings_products', 'savings_products.id', '=', 'savings_accounts.product_id')
                ->where('savings_accounts.institution_id', $institutionId)->where('savings_accounts.balance', '<', 0)
                ->groupBy('savings_accounts.branch_id', 'savings_products.coa_liability')->selectRaw('savings_accounts.branch_id, savings_products.coa_liability as account, -SUM(savings_accounts.balance) as amount')->get()
                ->groupBy(fn ($row) => ($row->branch_id ?? 0).'|'.($row->account !== null && $own->has($row->account) ? $row->account : $standard))->map(fn ($rows) => (float) $rows->sum('amount'));
            $held = JournalEntryLine::withoutGlobalScopes()->toBase()->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')->join('coas', 'coas.id', '=', 'journal_entry_lines.coa_id')
                ->where('journal_entries.institution_id', $institutionId)->where('journal_entries.reference_type', self::JOURNAL)->where('journal_entries.status', 'Posted')->where('coas.code', JournalPoster::OVERDRAFTS)
                ->groupBy('journal_entries.branch_id', 'journal_entries.reference_id')->selectRaw('journal_entries.branch_id, journal_entries.reference_id, SUM(debit) - SUM(credit) as amount')->get()
                ->mapWithKeys(fn ($row) => [($row->branch_id ?? 0).'|'.$row->reference_id => (float) $row->amount]);

            foreach ($wanted->keys()->merge($held->keys())->unique() as $where) {
                [$branch, $account] = array_map('intval', explode('|', $where));
                $this->journals->post($this->journals->overdrafts($institutionId, $branch ?: null, $account, round(($wanted[$where] ?? 0) - ($held[$where] ?? 0), 2), $date->toDateString()), again: true);
            }
        });
    }
}
