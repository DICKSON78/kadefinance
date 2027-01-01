<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Budget;
use App\Models\Coa;
use App\Models\InstitutionSetting;
use App\Models\JournalEntryLine;
use App\Models\Scopes\BranchScope;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** The plan of a year, for the whole institution or one branch, held against what the books say. */
class Budgets
{
    /** Whether a cost above its budget is refused. Otherwise it is only said. */
    public const STOP = 'budget_stop';

    public static function stops(int $institutionId): bool
    {
        return InstitutionSetting::getValue($institutionId, self::STOP) === '1';
    }

    /** What was planned from January until the end of a month. */
    public static function planned(Budget $budget, int $month): float
    {
        return round($budget->months ? array_sum(array_slice($budget->months, 0, $month)) : $budget->amount * $month / 12, 2);
    }

    /** Says by how much an account is over its plan for the year so far, or nothing. */
    public function overrun(int $institutionId, int $coaId, ?int $branchId, CarbonInterface $day): ?string
    {
        $budgets = Budget::where('institution_id', $institutionId)->where('coa_id', $coaId)->where('year', $day->year)->whereIn('branch_id', array_filter([0, $branchId], fn ($id) => $id !== null))->orderByDesc('branch_id')->get();
        $account = $budgets->isEmpty() ? null : Coa::withoutGlobalScopes()->find($coaId);
        if ($account?->type !== 'Expense') {
            return null;
        }
        foreach ($budgets as $budget) {
            $spent = (float) JournalEntryLine::withoutGlobalScopes()->toBase()->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')
                ->where('coa_id', $coaId)->where('journal_entries.status', 'Posted')->when($budget->branch_id, fn ($query, $branch) => $query->where('journal_entries.branch_id', $branch))
                ->where(fn ($kind) => $kind->whereNull('reference_type')->orWhereNotIn('reference_type', YearEnd::TYPES))
                ->whereDate('entry_date', '>=', CarbonImmutable::create($day->year))->whereDate('entry_date', '<=', $day->toImmutable()->endOfMonth())
                ->selectRaw('SUM(debit - credit) as amount')->value('amount');
            $over = round($spent - self::planned($budget, $day->month), 2);
            if ($over > 0) {
                $where = $budget->branch_id ? ' of '.Branch::withoutGlobalScope(BranchScope::class)->find($budget->branch_id)?->name : '';

                return "{$account->name}{$where} is now TZS ".number_format($over).' above its budget up to '.$day->format('F Y').'.';
            }
        }

        return null;
    }
}
