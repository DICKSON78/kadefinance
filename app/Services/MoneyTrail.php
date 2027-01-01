<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Coa;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\Scopes\BranchScope;
use App\Models\TillSession;
use App\Support\ReportPeriod;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The way of money through the institution, read from the posted journals alone: what each account held,
 * where money came from and went to, what was earned, and what was lost and where.
 */
class MoneyTrail
{
    /** Accounts of the books that hold losses, not the cost of running the place. */
    public const LOSSES = ['5500', '6150', '6800', '6810', '6820', '6850', '6860'];

    public function __construct(private readonly MoneyAccounts $accounts, private readonly LoanBook $book) {}

    /** @return Collection<int, array{coa: Coa, opening: float, in: float, out: float, closing: float}> */
    public function places(int $institutionId, ReportPeriod $period): Collection
    {
        $ids = $this->accounts->coaIds($institutionId);
        $opening = $this->accounts->balances($ids, $period->start->subDay()->toDateString());
        $moved = $this->lines($institutionId, $period)->whereIn('lines.coa_id', $ids)->groupBy('lines.coa_id')
            ->selectRaw('lines.coa_id, SUM(lines.debit) as money_in, SUM(lines.credit) as money_out')->get()->keyBy('coa_id');

        return Coa::whereIn('id', $ids)->orderBy('code')->get()->map(function (Coa $coa) use ($opening, $moved): array {
            $start = $opening[$coa->id] ?? 0.0;
            $in = round((float) ($moved[$coa->id]->money_in ?? 0), 2);
            $out = round((float) ($moved[$coa->id]->money_out ?? 0), 2);

            return ['coa' => $coa, 'opening' => $start, 'in' => $in, 'out' => $out, 'closing' => round($start + $in - $out, 2)];
        });
    }

    /**
     * Why money came in and went out. The other side of every journal that touched a money account says it, so the
     * two totals always differ by exactly what the accounts gained or lost.
     *
     * @return array{in: Collection<string, float>, out: Collection<string, float>}
     */
    public function reasons(int $institutionId, ReportPeriod $period): array
    {
        $ids = $this->accounts->coaIds($institutionId);
        $loans = $this->loanAccounts($institutionId);
        $in = $out = [];
        $rows = $this->lines($institutionId, $period)->whereNotIn('lines.coa_id', $ids)
            ->whereExists(fn (Builder $query) => $query->from('journal_entry_lines as money')->whereColumn('money.journal_id', 'journals.id')->whereIn('money.coa_id', $ids))
            ->groupBy('lines.coa_id', 'journals.reference_type')->selectRaw('lines.coa_id, journals.reference_type, SUM(lines.debit) as debit, SUM(lines.credit) as credit')->get();
        $coas = Coa::withoutGlobalScopes()->whereIn('id', $rows->pluck('coa_id')->unique())->get()->keyBy('id');

        foreach ($rows as $row) {
            [$cameFrom, $wentTo] = $this->names($coas[$row->coa_id], $loans);
            // What was undone is taken off the side it was on, not added to the other.
            if (str_ends_with((string) $row->reference_type, '_reversal')) {
                $in[$cameFrom] = ($in[$cameFrom] ?? 0) - $row->debit;
                $out[$wentTo] = ($out[$wentTo] ?? 0) - $row->credit;
            } else {
                $in[$cameFrom] = ($in[$cameFrom] ?? 0) + $row->credit;
                $out[$wentTo] = ($out[$wentTo] ?? 0) + $row->debit;
            }
        }
        $tidy = fn (array $sums): Collection => collect($sums)->map(fn ($sum) => round((float) $sum, 2))->filter()->sortDesc();

        return ['in' => $tidy($in), 'out' => $tidy($out)];
    }

    /**
     * @param  list<int>  $loans
     * @return array{string, string}
     */
    private function names(Coa $coa, array $loans): array
    {
        $code = (string) $coa->code;

        return match (true) {
            in_array($coa->id, $loans, true) => ['Principal paid back', 'Loans paid out'],
            $code === JournalPoster::INTEREST_INCOME => ['Interest', 'Interest given back'],
            $coa->type === 'Income' => ['Fees, charges and other income', 'Income given back'],
            in_array($code, self::LOSSES, true) => ['Losses made good', 'Losses'],
            $coa->type === 'Expense' => ['Costs given back', 'Running costs'],
            $coa->type === 'Equity', $code === JournalPoster::BANK_LOANS => ['Owners, lenders and grants', 'Back to owners and lenders'],
            in_array($code, ['2000', '2100', '2200', '2380', '2390'], true), str_starts_with($code, '20') => ['Savings and deposits of clients', 'Savings and deposits paid back'],
            str_starts_with($code, '27'), in_array($code, ['1520', ...JournalPoster::VICOBA_PLACES], true) => ['VICOBA groups', 'VICOBA groups'],
            in_array($code, ['2350', '1950'], true) => ['Staff', 'Staff'],
            in_array($code, ['1700', '1800'], true) => ['Office assets sold', 'Office assets bought'],
            $code === JournalPoster::BETWEEN_BRANCHES => ['From other branches', 'To other branches'],
            default => ['Others we owe or who owe us', 'Others we owe or who owe us'],
        };
    }

    /** @return list<int> The accounts that hold principal owed by borrowers. */
    public function loanAccounts(int $institutionId): array
    {
        return Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->where('code', JournalPoster::LOANS_PORTFOLIO)->pluck('id')
            ->merge(LoanProduct::withoutGlobalScopes()->where('institution_id', $institutionId)->whereNotNull('coa_loan_receivable')->pluck('coa_loan_receivable'))->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Loans from one day to another: what was owed, what was added and taken away, and what is owed.
     *
     * @return array{opening: float, given: float, returned: float, written_off: float, other: float, closing: float}
     */
    public function loans(int $institutionId, ReportPeriod $period): array
    {
        $ids = $this->loanAccounts($institutionId);
        $opening = array_sum($this->accounts->balances($ids, $period->start->subDay()->toDateString()));
        $kinds = $this->lines($institutionId, $period)->whereIn('lines.coa_id', $ids)->groupBy('journals.reference_type')
            ->selectRaw('journals.reference_type as kind, SUM(lines.debit - lines.credit) as amount')->pluck('amount', 'kind');
        $sum = fn (array $types): float => round((float) $kinds->only($types)->sum(), 2);
        $given = $sum(['loan_disbursement', 'loan_disbursement_reversal', 'loan_adjustment', 'loan_adjustment_reversal']);
        $returned = 0 - $sum(['loan_repayment', 'loan_repayment_reversal', 'loan_repayment_adjustment']);
        $lost = 0 - $sum(['loan_write_off', 'loan_write_off_reversal', 'loan_restructure']);
        $all = round((float) $kinds->sum(), 2);

        return ['opening' => round($opening, 2), 'given' => $given, 'returned' => $returned, 'written_off' => $lost, 'other' => round($all - $given + $returned + $lost, 2), 'closing' => round($opening + $all, 2)];
    }

    /** @return Collection<int, object{code: string, name: string, type: string, amount: float}> What was earned (above zero) and what it cost (below zero), largest first. */
    public function result(int $institutionId, ReportPeriod $period, ?int $branchId = null): Collection
    {
        return $this->lines($institutionId, $period)->join('coas', 'coas.id', '=', 'lines.coa_id')->whereIn('coas.type', ['Income', 'Expense'])
            ->where(fn (Builder $query) => $query->whereNull('journals.reference_type')->orWhereNotIn('journals.reference_type', YearEnd::TYPES))
            ->when($branchId, fn (Builder $query) => $query->where('journals.branch_id', $branchId))
            ->groupBy('coas.id', 'coas.code', 'coas.name', 'coas.type')->selectRaw('coas.code, coas.name, coas.type, SUM(lines.credit - lines.debit) as amount')->get()
            ->each(fn ($row) => $row->amount = round((float) $row->amount, 2))->filter(fn ($row) => $row->amount != 0)->sortByDesc(fn ($row) => abs($row->amount))->values();
    }

    /** @return Collection<int, array{name: string, given: float, returned: float, income: float, costs: float, losses: float, result: float}> */
    public function branches(int $institutionId, ReportPeriod $period): Collection
    {
        $loans = $this->loanAccounts($institutionId);
        $rows = $this->lines($institutionId, $period)->join('coas', 'coas.id', '=', 'lines.coa_id')
            ->where(fn (Builder $query) => $query->whereIn('coas.type', ['Income', 'Expense'])->orWhereIn('coas.id', $loans))
            ->where(fn (Builder $query) => $query->whereNull('journals.reference_type')->orWhereNotIn('journals.reference_type', YearEnd::TYPES))
            ->groupBy('journals.branch_id', 'coas.id', 'coas.code', 'coas.type', 'journals.reference_type')
            ->selectRaw('journals.branch_id, coas.id as coa_id, coas.code, coas.type, journals.reference_type as kind, SUM(lines.debit - lines.credit) as amount')->get();
        $names = Branch::withoutGlobalScope(BranchScope::class)->where('institution_id', $institutionId)->pluck('name', 'id');

        return $rows->groupBy(fn ($row) => (int) $row->branch_id)->map(function (Collection $rows, int $branch) use ($loans, $names): array {
            $of = fn (callable $which): float => round((float) $rows->filter($which)->sum('amount'), 2);
            $isLoan = fn ($row): bool => in_array((int) $row->coa_id, $loans, true);
            $income = 0 - $of(fn ($row) => $row->type === 'Income');
            $losses = $of(fn ($row) => $row->type === 'Expense' && in_array($row->code, self::LOSSES, true));
            $costs = $of(fn ($row) => $row->type === 'Expense' && ! in_array($row->code, self::LOSSES, true));

            return [
                'name' => $names[$branch] ?? 'Head office',
                'given' => $of(fn ($row) => $isLoan($row) && (str_starts_with((string) $row->kind, 'loan_disbursement') || (str_starts_with((string) $row->kind, 'loan_adjustment')))),
                'returned' => 0 - $of(fn ($row) => $isLoan($row) && str_starts_with((string) $row->kind, 'loan_repayment')),
                'income' => $income, 'costs' => $costs, 'losses' => $losses, 'result' => round($income - $costs - $losses, 2),
            ];
        })->sortByDesc('result')->values();
    }

    /**
     * Money that will not come back, and the place where it was lost.
     *
     * @return Collection<int, array{what: string, where: string, who: string, amount: float, count: int, link: ?string}>
     */
    public function losses(ReportPeriod $period): Collection
    {
        $between = [$period->start->startOfDay(), $period->end->endOfDay()];
        $loans = Loan::whereBetween('written_off_at', $between)->with(['branch', 'product:id,name', 'loanOfficer:id,name'])->withSum(['recoveries as recovered' => fn ($query) => $query->whereNull('reversed_at')], 'amount')->get()
            ->groupBy(fn (Loan $loan) => $loan->branch_id.'|'.$loan->product_id.'|'.$loan->loan_officer_id)
            ->map(fn (Collection $same) => ['what' => 'Loans written off', 'where' => implode(', ', array_filter([$same[0]->branch?->name, $same[0]->product?->name])), 'who' => $same[0]->loanOfficer?->name ?? 'No officer',
                'amount' => round((float) $same->sum('written_off_amount') - (float) $same->sum('recovered'), 2), 'count' => $same->count(), 'link' => route('loans.written_off')]);
        $tills = TillSession::whereBetween('closed_at', $between)->where('difference', '<', 0)->with(['user:id,name', 'branch:id,name'])->get()->groupBy('user_id')
            ->map(fn (Collection $same) => ['what' => 'Cash missing from the till', 'where' => $same[0]->branch?->name ?? 'Head office', 'who' => $same[0]->user?->name ?? 'Unknown', 'amount' => round(-(float) $same->sum('difference'), 2), 'count' => $same->count(), 'link' => route('accounting.till')]);

        return $loans->values()->concat($tills->values())->filter(fn (array $row) => $row['amount'] > 0)->sortByDesc('amount')->values();
    }

    /**
     * The books against the records they were made from. Nothing may be left between them.
     *
     * @return list<array{what: string, books: float, records: float, difference: float}>
     */
    public function proof(int $institutionId, string $date): array
    {
        $loanBooks = array_sum($this->accounts->balances($this->loanAccounts($institutionId), $date));
        $loans = (float) $this->book->at($date)->sum(fn (array $row) => $row['principal'] - $row['loan']->partnerPrincipal($row['principal']));
        $rows = [['Principal owed by borrowers', $loanBooks, $loans]];

        // Balances of savings are kept only as they are now.
        if ($date >= today()->toDateString()) {
            $savings = Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->where('code', JournalPoster::CLIENT_SAVINGS)->pluck('id')
                ->merge(SavingsProduct::withoutGlobalScopes()->where('institution_id', $institutionId)->whereNotNull('coa_liability')->pluck('coa_liability'))->unique()->values()->all();
            $overdrawn = Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->where('code', JournalPoster::OVERDRAFTS)->pluck('id')->all();
            $rows[] = ['Savings owed to clients', 0 - array_sum($this->accounts->balances([...$savings, ...$overdrawn])), (float) SavingsAccount::sum('balance')];
        }

        return array_map(fn (array $row) => ['what' => $row[0], 'books' => round($row[1], 2), 'records' => round($row[2], 2), 'difference' => round($row[1] - $row[2], 2)], $rows);
    }

    private function lines(int $institutionId, ReportPeriod $period): Builder
    {
        return DB::table('journal_entry_lines as lines')->join('journal_entries as journals', 'journals.id', '=', 'lines.journal_id')
            ->where('journals.institution_id', $institutionId)->where('journals.status', 'Posted')
            ->whereDate('journals.entry_date', '>=', $period->start)->whereDate('journals.entry_date', '<=', $period->end)
            ->when(BranchScope::branchId(), fn (Builder $query, int $branch) => $query->where('journals.branch_id', $branch));
    }
}
