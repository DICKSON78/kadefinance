<?php

namespace App\Services;

use App\Models\AccountingPeriod;
use App\Models\BankReconciliation;
use App\Models\BankStatementLine;
use App\Models\Client;
use App\Models\Coa;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanRepayment;
use App\Models\MoneySending;
use App\Models\PayrollEmployee;
use App\Models\SavingsTransaction;
use App\Models\TillSession;
use App\Models\User;
use App\Support\Abilities;
use App\Support\MoneyPlaces;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Goes through every record of an institution, not a sample, and picks out what an auditor would ask about.
 * A row here is a question, not a verdict: somebody still has to look at the papers.
 *
 * @phpstan-type Row array{what: string, detail: string, who: ?string, on: ?string, amount: ?float, link: ?string}
 */
class AuditChecks
{
    /** Key => group, what it looks for, why it matters, how serious it is, and the kind of institution. */
    public const CHECKS = [
        'unbalanced' => ['Books', 'Journals that do not balance', 'Debit and credit must be equal in every journal.', 'High'],
        'stray' => ['Books', 'Journals that belong to nobody', 'They use the accounts of this institution but carry no institution, or another one, so reports leave them out.', 'High'],
        'ahead' => ['Books', 'Journals dated in the future', 'Money cannot have moved on a day that has not come.', 'High'],
        'loan_ledger' => ['Books', 'Loans that differ from the books', 'The principal owed on each loan against what the ledger holds for it.', 'High', 'lenders'],
        'savings_ledger' => ['Books', 'Savings that differ from the books', 'What clients are shown against what the ledger says we owe them.', 'High', 'lenders'],
        'no_journal' => ['Books', 'Money moved without a journal', 'A payout or a payment that never reached the books.', 'High', 'lenders'],
        'closed_period' => ['Books', 'Written into a closed period', 'Reports already given out would no longer be true.', 'High'],
        'backdated' => ['Books', 'Written long after the day they carry', 'Entries dated more than three days before they were typed in.', 'Medium'],
        'odd_hours' => ['Books', 'Money moved at night', 'Typed in between 21:00 and 05:00.', 'Low'],
        'manual' => ['Books', 'Journals written by hand on money or loans', 'These accounts are normally moved by the work itself.', 'Medium'],
        'voided' => ['Books', 'Journals that were voided', 'Each one needs a reason.', 'Low'],
        'below_zero' => ['Money accounts', 'Accounts that went below zero', 'Nobody can pay out money that is not there.', 'High'],
        'not_reconciled' => ['Money accounts', 'Accounts not agreed with the bank', 'They moved, and nobody finished a reconciliation up to the end of the dates.', 'High'],
        'bank_lines' => ['Money accounts', 'Lines of the bank nobody explained', 'The bank saw money that the books do not know.', 'High'],
        'tills' => ['Money accounts', 'Cash missing from tills', 'Counted less than the books expected.', 'Medium'],
        'one_person' => ['Loans paid out', 'One person did what two should', 'The same person prepared and approved a loan, or approved it and paid it out.', 'High', 'lenders'],
        'sent_elsewhere' => ['Loans paid out', 'Sent somewhere else than asked', 'The payout went to another account than the one on the application.', 'High', 'lenders'],
        'shared_account' => ['Loans paid out', 'One account, many borrowers', 'Loans of different clients were received by the same account.', 'High', 'lenders'],
        'not_confirmed' => ['Loans paid out', 'Nobody confirmed it arrived', 'Sent more than three days before the end of the dates, or known not to have arrived.', 'Medium', 'lenders'],
        'goods' => ['Loans paid out', 'Goods nobody saw delivered', 'The seller was paid more than seven days before the end of the dates, and nobody confirmed that the borrower has the goods.', 'High', 'lenders'],
        'papers' => ['Loans paid out', 'Paid out without the papers', 'Papers the institution asks for are missing on these loans.', 'Medium', 'lenders'],
        'staff' => ['Loans paid out', 'Loans to staff', 'The phone or identity number of the borrower is that of somebody on the staff.', 'Medium', 'lenders'],
        'twins' => ['Loans paid out', 'Clients who may be one person', 'Different clients with the same identity number or phone, and a loan.', 'High', 'lenders'],
        'twice' => ['Money received', 'Payments that may be written twice', 'The same loan, day and amount, or the same reference more than once.', 'High', 'lenders'],
        'reversed' => ['Money received', 'Payments taken back', 'A receipt was given and then removed.', 'Medium', 'lenders'],
        'rates' => ['Money accounts', 'Exchange rates left old', 'Loans or accounts in another currency whose rate is more than a week old, or that did not follow it.', 'Medium'],
        'expenses_twice' => ['Costs and losses', 'Expenses that may be paid twice', 'The same payee and amount within seven days.', 'Medium'],
        'losses' => ['Costs and losses', 'Written off, waived or forgiven', 'Money the institution gave up, and who decided it.', 'Medium', 'lenders'],
        'powers' => ['People', 'One person who can do it all', 'They can approve a loan and also pay it out, or write journals and also pay.', 'Medium'],
        'asleep' => ['People', 'Users who no longer sign in', 'Not seen for 90 days and still able to enter.', 'Low'],
    ];

    private const RISKS = ['High' => 0, 'Medium' => 1, 'Low' => 2];

    public function __construct(private readonly MoneyAccounts $accounts, private readonly MoneyTrail $trail, private readonly LoanBook $book, private readonly LoanPapers $papers) {}

    /** @return array<string, array{group: string, title: string, why: string, risk: string}> */
    public static function forKind(bool $isInsurer): array
    {
        return array_map(fn (array $check) => ['group' => $check[0], 'title' => $check[1], 'why' => $check[2], 'risk' => $check[3]],
            array_filter(self::CHECKS, fn (array $check) => ! isset($check[4]) || ($check[4] === 'insurers') === $isInsurer));
    }

    /**
     * Every check with how many it found, the serious ones first.
     *
     * @return Collection<string, array{group: string, title: string, why: string, risk: string, count: int, amount: float}>
     */
    public function all(int $institutionId, ReportPeriod $period, bool $isInsurer): Collection
    {
        return collect(self::forKind($isInsurer))->map(function (array $check, string $key) use ($institutionId, $period): array {
            $rows = $this->run($key, $institutionId, $period);

            return [...$check, 'count' => $rows->count(), 'amount' => round((float) $rows->sum(fn (array $row) => abs((float) $row['amount'])), 2)];
        })->sortBy(fn (array $check) => [$check['count'] ? 0 : 1, self::RISKS[$check['risk']]]);
    }

    /** @return Collection<int, Row> */
    public function run(string $key, int $institutionId, ReportPeriod $period): Collection
    {
        return match ($key) {
            'unbalanced' => $this->unbalanced($institutionId, $period),
            'stray' => JournalEntry::withoutGlobalScopes()->whereHas('lines', fn ($query) => $query->whereIn('coa_id', Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->select('id')))
                ->where(fn ($query) => $query->whereNull('institution_id')->orWhere('institution_id', '!=', $institutionId))->with(['lines', 'createdBy:id,name'])->get()->toBase()
                ->map(fn (JournalEntry $journal) => [...$this->journalRow($journal, $journal->institution_id ? 'Belongs to another institution' : 'No institution'), 'link' => null]),
            'ahead' => JournalEntry::where('status', 'Posted')->whereDate('entry_date', '>', today())->with(['lines', 'createdBy:id,name'])->orderBy('entry_date')->get()->toBase()
                ->map(fn (JournalEntry $journal) => $this->journalRow($journal, 'Written on '.$journal->created_at->format('d M Y'))),
            'loan_ledger' => $this->loanLedger($institutionId, $period),
            'savings_ledger' => $this->savingsLedger($institutionId, $period),
            'no_journal' => $this->withoutJournal($institutionId, $period),
            'closed_period' => $this->intoClosedPeriod($institutionId, $period),
            'backdated' => $this->backdated($period),
            'odd_hours' => $this->oddHours($institutionId, $period),
            'manual' => $this->byHand($institutionId, $period),
            'voided' => $this->journals($period, 'Voided')->with('lines')->get()->map(fn (JournalEntry $journal) => $this->journalRow($journal, 'Voided')),
            'below_zero' => $this->belowZero($institutionId, $period),
            'not_reconciled' => $this->notReconciled($institutionId, $period),
            'bank_lines' => BankStatementLine::whereDoesntHave('matches')->whereDate('happened_on', '>=', $period->start)->whereDate('happened_on', '<=', $period->end)->orderBy('happened_on')->get()
                ->map(fn (BankStatementLine $line) => $this->row($line->reference ?: 'Line of the bank', (string) $line->description, null, $line->happened_on, $line->amount, route('accounting.reconciliation.lines', $line->coa_id))),
            'tills' => TillSession::whereBetween('closed_at', $this->days($period))->where('difference', '<', 0)->with(['user:id,name', 'branch:id,name'])->get()
                ->map(fn (TillSession $till) => $this->row('Till of '.($till->user?->name ?? 'somebody who left'), ($till->branch?->name ?? 'Head office').($till->note ? ': '.$till->note : ''), $till->user?->name, $till->closed_at, -(float) $till->difference, route('accounting.till.show', $till->id))),
            'one_person' => $this->onePerson($period),
            'sent_elsewhere' => $this->sentElsewhere($period),
            'shared_account' => $this->sharedAccounts($period),
            'not_confirmed' => $this->sendings($period)->where(fn ($query) => $query->where('status', MoneySending::NOT_RECEIVED)->orWhere(fn ($sent) => $sent->where('status', MoneySending::SENT)->whereDate('sent_on', '<', $period->end->subDays(3))))->get()
                ->map(fn (MoneySending $sending) => $this->sendingRow($sending, MoneySending::STATUSES[$sending->status][0].($sending->settled_note ? ': '.$sending->settled_note : ''))),
            'rates' => $this->oldRates($institutionId),
            'goods' => $this->paidOut($period)->where('gives', GoodsLoans::GOODS)->whereDate('disbursement_date', '<', $period->end->subDays(7))->whereHas('goods', fn ($query) => $query->whereNull('delivered_on'))->with(['vendor', 'goods'])->get()->toBase()
                ->map(fn (Loan $loan) => $this->loanRow($loan, $loan->vendor?->name.': '.$loan->goods->whereNull('delivered_on')->pluck('description')->implode(', '), null)),
            'papers' => $this->withoutPapers($period),
            'staff' => $this->toStaff($institutionId, $period),
            'twins' => $this->twins(),
            'twice' => $this->paidTwice($period),
            'reversed' => $this->reversed($period),
            'expenses_twice' => $this->expensesTwice($period),
            'losses' => $this->givenUp($period),
            'powers' => $this->powers($institutionId),
            'asleep' => User::where('institution_id', $institutionId)->where('is_active', true)->where('created_at', '<', now()->subDays(90))->where(fn ($query) => $query->whereNull('last_login_at')->orWhere('last_login_at', '<', now()->subDays(90)))->get()
                ->map(fn (User $user) => $this->row($user->name, $user->account_type.', '.($user->last_login_at ? 'last signed in '.CarbonImmutable::parse($user->last_login_at)->format('d M Y') : 'never signed in'), $user->name, null, null, null)),
        };
    }

    /** @return Row */
    private function row(string $what, string $detail, ?string $who, \DateTimeInterface|string|null $on, ?float $amount, ?string $link): array
    {
        return ['what' => $what, 'detail' => $detail, 'who' => $who, 'on' => $on ? CarbonImmutable::parse($on)->toDateString() : null, 'amount' => $amount === null ? null : round($amount, 2), 'link' => $link];
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function days(ReportPeriod $period): array
    {
        return [$period->start->startOfDay(), $period->end->endOfDay()];
    }

    /** @return \Illuminate\Database\Eloquent\Builder<JournalEntry> */
    private function journals(ReportPeriod $period, string $status = 'Posted'): \Illuminate\Database\Eloquent\Builder
    {
        return JournalEntry::where('status', $status)->whereDate('entry_date', '>=', $period->start)->whereDate('entry_date', '<=', $period->end)->with('createdBy:id,name')->orderBy('entry_date')->orderBy('id');
    }

    /** @return Row */
    private function journalRow(JournalEntry $journal, string $detail, ?float $amount = null): array
    {
        return $this->row($journal->journal_no, trim($journal->description.'. '.$detail, '. '), $journal->createdBy?->name ?? 'The system', $journal->entry_date, $amount ?? (float) $journal->lines->sum('debit'), route('accounting.journals.show', $journal->id));
    }

    /** @return Collection<int, Row> */
    private function unbalanced(int $institutionId, ReportPeriod $period): Collection
    {
        $sums = DB::table('journal_entry_lines as lines')->join('journal_entries as journals', 'journals.id', '=', 'lines.journal_id')->where('journals.institution_id', $institutionId)->where('journals.status', 'Posted')
            ->whereDate('journals.entry_date', '>=', $period->start)->whereDate('journals.entry_date', '<=', $period->end)
            ->groupBy('lines.journal_id')->havingRaw('ABS(SUM(lines.debit) - SUM(lines.credit)) >= 0.01')->selectRaw('lines.journal_id, SUM(lines.debit) - SUM(lines.credit) as gap')->pluck('gap', 'journal_id');

        return JournalEntry::with(['createdBy:id,name'])->findMany($sums->keys())->toBase()->map(fn (JournalEntry $journal) => $this->journalRow($journal, 'Debit and credit differ', (float) $sums[$journal->id]));
    }

    /** @return Collection<int, Row> */
    private function loanLedger(int $institutionId, ReportPeriod $period): Collection
    {
        $books = DB::table('journal_entry_lines as lines')->join('journal_entries as journals', 'journals.id', '=', 'lines.journal_id')->where('journals.institution_id', $institutionId)->where('journals.status', 'Posted')
            ->whereDate('journals.entry_date', '<=', $period->end)->whereIn('lines.coa_id', $this->trail->loanAccounts($institutionId))
            ->groupBy('lines.loan_id')->selectRaw('lines.loan_id, SUM(lines.debit - lines.credit) as amount')->get()->mapWithKeys(fn ($row) => [(int) $row->loan_id => round((float) $row->amount, 2)]);
        $owed = $this->book->at($period->end)->mapWithKeys(fn (array $row) => [$row['loan']->id => round($row['principal'] - $row['loan']->partnerPrincipal($row['principal']), 2)]);
        $gaps = $books->keys()->merge($owed->keys())->unique()->mapWithKeys(fn (int $id) => [$id => round(($books[$id] ?? 0) - ($owed[$id] ?? 0), 2)])->filter(fn (float $gap) => abs($gap) >= 1);
        $loans = Loan::withoutGlobalScopes()->with('client:id,first_name,last_name')->findMany($gaps->keys())->keyBy('id');

        return $gaps->map(function (float $gap, int $id) use ($loans, $books, $owed): array {
            $loan = $loans[$id] ?? null;

            return $this->row($loan?->loan_no ?? 'Not tied to a loan', ($loan?->client?->full_name ? $loan->client->full_name.'. ' : '').'Books '.number_format($books[$id] ?? 0).', loan '.number_format($owed[$id] ?? 0), null, null, $gap, $loan ? route('loans.show', $loan->id) : null);
        })->sortByDesc(fn (array $row) => abs($row['amount']))->values();
    }

    /** @return Collection<int, Row> */
    private function savingsLedger(int $institutionId, ReportPeriod $period): Collection
    {
        return collect($this->trail->proof($institutionId, $period->end->toDateString()))->skip(1)->filter(fn (array $row) => abs($row['difference']) >= 1)
            ->map(fn (array $row) => $this->row($row['what'], 'Books '.number_format($row['books']).', accounts of clients '.number_format($row['records']), null, $period->end, $row['difference'], route('accounting.money')))->values();
    }

    /** @return Collection<int, Row> */
    private function withoutJournal(int $institutionId, ReportPeriod $period): Collection
    {
        $booked = fn (Builder $query, string $table, array $types) => $query->from('journal_entries')->whereColumn('journal_entries.reference_id', $table.'.id')->whereIn('journal_entries.reference_type', $types)->where('journal_entries.institution_id', $institutionId)->where('journal_entries.status', 'Posted');
        $loans = Loan::whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off'])->whereDate('disbursement_date', '>=', $period->start)->whereDate('disbursement_date', '<=', $period->end)
            ->whereNotExists(fn (Builder $query) => $booked($query, 'loans', ['loan_disbursement', 'opening_loan']))->with('client:id,first_name,last_name')->get()
            ->map(fn (Loan $loan) => $this->row($loan->loan_no, 'Payout to '.($loan->client?->full_name ?? 'a client'), null, $loan->disbursement_date, (float) ($loan->disbursed_amount ?? $loan->applied_amount), route('loans.show', $loan->id)));
        $payments = $this->payments($period)->whereNull('reversed_at')->whereNotExists(fn (Builder $query) => $booked($query, 'loan_repayments', ['loan_repayment']))->get()
            ->map(fn (LoanRepayment $payment) => $this->paymentRow($payment, 'Payment'));

        return $loans->toBase()->concat($payments)->values();
    }

    /** @return Collection<int, Row> */
    private function intoClosedPeriod(int $institutionId, ReportPeriod $period): Collection
    {
        return AccountingPeriod::where('institution_id', $institutionId)->whereNotNull('closed_at')->whereDate('end_date', '>=', $period->start)->whereDate('start_date', '<=', $period->end)->get()
            ->flatMap(fn (AccountingPeriod $closed) => JournalEntry::where('status', 'Posted')->whereDate('entry_date', '>=', $closed->start_date)->whereDate('entry_date', '<=', $closed->end_date)->where('created_at', '>', $closed->closed_at)->with(['createdBy:id,name', 'lines'])->get()
                ->reject(fn (JournalEntry $journal) => in_array($journal->reference_type, YearEnd::TYPES, true))
                ->map(fn (JournalEntry $journal) => $this->journalRow($journal, $closed->name.' was closed on '.$closed->closed_at->format('d M Y').', this was written on '.$journal->created_at->format('d M Y'))))->unique('link')->values();
    }

    /** @return Collection<int, Row> */
    private function backdated(ReportPeriod $period): Collection
    {
        // What the system writes by itself, and balances brought over from another system, carry earlier days on purpose.
        return $this->journals($period)->whereNotNull('created_by')->where(fn ($query) => $query->whereNull('reference_type')->orWhereNotIn('reference_type', ['opening_loan', 'opening_savings', 'vicoba_opening', ...YearEnd::TYPES]))->with('lines')->lazy(500)
            ->filter(fn (JournalEntry $journal) => $journal->entry_date->copy()->startOfDay()->diffInDays($journal->created_at->copy()->startOfDay()) > 3)
            ->map(fn (JournalEntry $journal) => $this->journalRow($journal, 'Written on '.$journal->created_at->format('d M Y').', '.(int) $journal->entry_date->copy()->startOfDay()->diffInDays($journal->created_at->copy()->startOfDay()).' days later'))->collect()->values();
    }

    /** @return Collection<int, Row> */
    private function oddHours(int $institutionId, ReportPeriod $period): Collection
    {
        return $this->journals($period)->whereNotNull('created_by')->whereHas('lines', fn ($query) => $query->whereIn('coa_id', $this->accounts->coaIds($institutionId)))->with('lines')->lazy(500)
            ->filter(fn (JournalEntry $journal) => $journal->created_at->hour >= 21 || $journal->created_at->hour < 5)
            ->map(fn (JournalEntry $journal) => $this->journalRow($journal, 'Written at '.$journal->created_at->format('H:i')))->collect()->values();
    }

    /** @return Collection<int, Row> */
    private function byHand(int $institutionId, ReportPeriod $period): Collection
    {
        $watched = [...$this->accounts->coaIds($institutionId), ...$this->trail->loanAccounts($institutionId)];

        return $this->journals($period)->where(fn ($query) => $query->whereNull('reference_type')->orWhereNotIn('reference_type', JournalPoster::AUTOMATIC_TYPES))->whereHas('lines', fn ($query) => $query->whereIn('coa_id', $watched))->with('lines.coa:id,name')->get()->toBase()
            ->map(fn (JournalEntry $journal) => $this->journalRow($journal, 'On '.$journal->lines->whereIn('coa_id', $watched)->pluck('coa.name')->unique()->implode(' and '), (float) $journal->lines->whereIn('coa_id', $watched)->max(fn ($line) => max($line->debit, $line->credit))));
    }

    /** @return Collection<int, Row> */
    private function belowZero(int $institutionId, ReportPeriod $period): Collection
    {
        $ids = $this->accounts->coaIds($institutionId);
        $held = $this->accounts->balances($ids, $period->start->subDay()->toDateString());
        $moves = DB::table('journal_entry_lines as lines')->join('journal_entries as journals', 'journals.id', '=', 'lines.journal_id')->where('journals.institution_id', $institutionId)->where('journals.status', 'Posted')->whereIn('lines.coa_id', $ids)
            ->whereDate('journals.entry_date', '>=', $period->start)->whereDate('journals.entry_date', '<=', $period->end)->groupBy('lines.coa_id', 'journals.entry_date')->orderBy('journals.entry_date')
            ->selectRaw('lines.coa_id, journals.entry_date as day, SUM(lines.debit - lines.credit) as net')->get()->groupBy('coa_id');

        return Coa::whereIn('id', $ids)->get()->toBase()->map(function (Coa $coa) use ($held, $moves, $period): ?array {
            $balance = $lowest = $held[$coa->id] ?? 0.0;
            $first = $worst = $balance < 0 ? $period->start->toDateString() : null;
            foreach ($moves[$coa->id] ?? [] as $move) {
                $balance = round($balance + $move->net, 2);
                if ($balance < 0) {
                    $first ??= substr($move->day, 0, 10);
                    [$lowest, $worst] = $balance < $lowest ? [$balance, substr($move->day, 0, 10)] : [$lowest, $worst];
                }
            }

            return $first ? $this->row($coa->name, 'First below zero on '.CarbonImmutable::parse($first)->format('d M Y').', lowest on '.CarbonImmutable::parse($worst)->format('d M Y'), null, $first, $lowest, route('accounting.ledger', ['coa_id' => $coa->id] + $period->query())) : null;
        })->filter()->values();
    }

    /** @return Collection<int, Row> */
    private function notReconciled(int $institutionId, ReportPeriod $period): Collection
    {
        $until = BankReconciliation::where('reconciled', true)->groupBy('coa_id')->selectRaw('coa_id, MAX(ended_at) as day')->pluck('day', 'coa_id');

        return $this->trail->places($institutionId, $period)->filter(fn (array $place) => $place['in'] > 0 || $place['out'] > 0)
            // Cash is counted in the tills; the bank and the networks give statements.
            ->reject(fn (array $place) => (string) $place['coa']->code === JournalPoster::CASH)->filter(fn (array $place) => substr((string) ($until[$place['coa']->id] ?? ''), 0, 10) < $period->end->toDateString())
            ->map(fn (array $place) => $this->row($place['coa']->name, isset($until[$place['coa']->id]) ? 'Agreed only up to '.CarbonImmutable::parse($until[$place['coa']->id])->format('d M Y') : 'Never agreed with a statement', null, null, $place['closing'], route('accounting.reconciliation.create', ['coa_id' => $place['coa']->id])))->values();
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Loan> */
    private function paidOut(ReportPeriod $period): \Illuminate\Database\Eloquent\Builder
    {
        return Loan::whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off'])->whereDate('disbursement_date', '>=', $period->start)->whereDate('disbursement_date', '<=', $period->end)->with('client')->orderBy('disbursement_date');
    }

    /** @return Row */
    private function loanRow(Loan $loan, string $detail, ?string $who): array
    {
        return $this->row($loan->loan_no, ($loan->client?->full_name ?? 'A client').'. '.$detail, $who, $loan->disbursement_date, (float) ($loan->disbursed_amount ?? $loan->applied_amount), route('loans.show', $loan->id));
    }

    /** @return Collection<int, Row> */
    private function onePerson(ReportPeriod $period): Collection
    {
        $loans = $this->paidOut($period)->whereNotNull('approved_by')->where(fn ($query) => $query->whereColumn('approved_by', 'created_by')->orWhereColumn('approved_by', 'disbursed_by'))->get()->toBase();
        $names = User::whereIn('id', $loans->pluck('approved_by')->unique())->pluck('name', 'id');

        return $loans->map(fn (Loan $loan) => $this->loanRow($loan, 'The same person '.implode(', ', array_filter([(int) $loan->created_by === (int) $loan->approved_by ? 'prepared' : null, 'approved', (int) $loan->disbursed_by === (int) $loan->approved_by ? 'paid out' : null])), $names[$loan->approved_by] ?? null));
    }

    /** @return \Illuminate\Database\Eloquent\Builder<MoneySending> */
    private function sendings(ReportPeriod $period): \Illuminate\Database\Eloquent\Builder
    {
        return MoneySending::whereDate('sent_on', '>=', $period->start)->whereDate('sent_on', '<=', $period->end)->where('status', '!=', MoneySending::TAKEN_BACK)->with(['loan', 'client', 'sender:id,name'])->orderBy('sent_on');
    }

    /** @return Row */
    private function sendingRow(MoneySending $sending, string $detail): array
    {
        return $this->row($sending->loan?->loan_no ?? 'A loan', ($sending->client?->full_name ?? 'A client').', '.$sending->place().' '.$sending->account_no.'. '.$detail, $sending->sender?->name, $sending->sent_on, $sending->amount, route('loans.show', $sending->loan_id));
    }

    /** @return Collection<int, Row> */
    private function sentElsewhere(ReportPeriod $period): Collection
    {
        return $this->sendings($period)->get()->toBase()->filter(function (MoneySending $sending): bool {
            $loan = $sending->loan;

            return $loan?->payout_method && ($loan->payout_method !== $sending->method || ($sending->method !== 'Cash' && filled($loan->payout_account)
                && ($loan->payout_provider !== $sending->provider || MoneyPlaces::account($sending->method, $loan->payout_account) !== $sending->account_no)));
        })->map(fn (MoneySending $sending) => $this->sendingRow($sending, 'Asked for '.MoneyPlaces::name($sending->loan->payout_method, $sending->loan->payout_provider).' '.$sending->loan->payout_account.($sending->note ? '. Reason: '.$sending->note : '')))->values();
    }

    /** @return Collection<int, Row> */
    private function sharedAccounts(ReportPeriod $period): Collection
    {
        // Looked for in all the years, because the second loan may come much later than the first.
        return MoneySending::whereNotNull('account_no')->whereNull('vendor_id')->where('status', '!=', MoneySending::TAKEN_BACK)->with(['client', 'loan:id,loan_no'])->get()->toBase()->groupBy(fn (MoneySending $sending) => $sending->method.'|'.$sending->provider.'|'.$sending->account_no)
            ->filter(fn (Collection $same) => $same->pluck('client_id')->unique()->count() > 1 && $same->contains(fn (MoneySending $sending) => $sending->sent_on->betweenIncluded($period->start, $period->end)))
            ->map(fn (Collection $same) => $this->row($same[0]->place().' '.$same[0]->account_no, $same->unique('client_id')->map(fn (MoneySending $sending) => $sending->client?->full_name.' ('.$sending->loan?->loan_no.')')->implode(', '), $same[0]->account_name, $same->max('sent_on'), (float) $same->sum('amount'), route('loans.show', $same->last()->loan_id)))->values();
    }

    /** @return Collection<int, Row> */
    private function withoutPapers(ReportPeriod $period): Collection
    {
        return $this->paidOut($period)->with(['product', 'documents', 'guarantor1', 'guarantor2', 'collaterals'])->lazy(200)->map(function (Loan $loan): ?array {
            $missing = $this->papers->missing($loan, LoanPapers::PAY);

            return $missing ? $this->loanRow($loan, 'Missing: '.implode(', ', $missing).($loan->papers_note ? '. Reason: '.$loan->papers_note : ''), null) : null;
        })->filter()->collect()->values();
    }

    /** One way of writing an identity number. */
    private function plain(?string $number): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $number));
    }

    /** @return Collection<int, Row> */
    private function toStaff(int $institutionId, ReportPeriod $period): Collection
    {
        $phones = $numbers = [];
        foreach (User::where('institution_id', $institutionId)->whereNotNull('phone')->get(['name', 'phone']) as $user) {
            $phones[MoneyPlaces::phone($user->phone) ?? ''] = $user->name;
        }
        foreach (PayrollEmployee::where('institution_id', $institutionId)->get(['first_name', 'last_name', 'phone', 'id_number']) as $employee) {
            $phones[MoneyPlaces::phone($employee->phone) ?? ''] = $employee->first_name.' '.$employee->last_name;
            $numbers[$this->plain($employee->id_number)] = $employee->first_name.' '.$employee->last_name;
        }
        unset($phones[''], $numbers['']);

        return $this->paidOut($period)->get()->toBase()->map(function (Loan $loan) use ($phones, $numbers): ?array {
            $phone = MoneyPlaces::phone($loan->client?->phone);
            $name = $numbers[$this->plain($loan->client?->id_number)] ?? ($phone ? $phones[$phone] ?? null : null) ?? ($loan->payout_method === 'Mobile_Money' ? $phones[MoneyPlaces::phone($loan->payout_account) ?? ''] ?? null : null);

            return $name ? $this->loanRow($loan, 'Shares a phone or identity number with '.$name, $name) : null;
        })->filter()->values();
    }

    /** @return Collection<int, Row> */
    private function twins(): Collection
    {
        $clients = Client::whereHas('loans', fn ($query) => $query->whereNotNull('disbursement_date'))->with(['loans' => fn ($query) => $query->whereNotNull('disbursement_date')])->get()->toBase();
        $same = fn (string $what, callable $key): Collection => $clients->groupBy($key)->forget('')->filter(fn (Collection $group) => $group->count() > 1)
            ->map(fn (Collection $group) => $this->row($what, $group->map(fn (Client $client) => $client->full_name.' ('.$client->client_no.')')->implode(', '), null, null, (float) $group->sum(fn (Client $client) => $client->loans->sum('disbursed_amount')), route('clients.show', $group->last()->id)))->values();

        return $same('Same identity number', fn (Client $client) => $this->plain($client->id_number))->concat($same('Same phone', fn (Client $client) => MoneyPlaces::phone($client->phone) ?? ''))->unique('detail')->values();
    }

    /** @return \Illuminate\Database\Eloquent\Builder<LoanRepayment> */
    private function payments(ReportPeriod $period): \Illuminate\Database\Eloquent\Builder
    {
        return LoanRepayment::whereDate('payment_date', '>=', $period->start)->whereDate('payment_date', '<=', $period->end)->with('loan:id,loan_no')->orderBy('payment_date');
    }

    /** @return Row */
    private function paymentRow(LoanRepayment $payment, string $detail, ?string $who = null): array
    {
        return $this->row($payment->payment_no ?? 'Payment', $detail.' on '.($payment->loan?->loan_no ?? 'a loan'), $who, $payment->payment_date, (float) $payment->amount, route('loans.show', $payment->loan_id));
    }

    /** @return Collection<int, Row> */
    private function paidTwice(ReportPeriod $period): Collection
    {
        $payments = $this->payments($period)->whereNull('reversed_at')->get()->toBase();
        $names = User::whereIn('id', $payments->pluck('created_by')->filter()->unique())->pluck('name', 'id');
        $rows = fn (string $detail, callable $key): Collection => $payments->groupBy($key)->forget('')->filter(fn (Collection $same) => $same->count() > 1)
            ->flatMap(fn (Collection $same) => $same->slice(1)->map(fn (LoanRepayment $payment) => $this->paymentRow($payment, $detail.' '.$same[0]->payment_no.',', $names[$payment->created_by] ?? null)));

        return $rows('Same day and amount as', fn (LoanRepayment $payment) => $payment->loan_id.'|'.$payment->payment_date->toDateString().'|'.$payment->amount)
            // One transfer can pay for several loans of a group, so only the same loan counts.
            ->concat($rows('Same reference as', fn (LoanRepayment $payment) => filled($payment->reference) ? $payment->loan_id.'|'.mb_strtoupper(trim($payment->reference)) : ''))->unique('what')->values();
    }

    /** @return Collection<int, Row> */
    private function reversed(ReportPeriod $period): Collection
    {
        $payments = LoanRepayment::withoutGlobalScope('not_reversed')->whereBetween('reversed_at', $this->days($period))->with('loan:id,loan_no')->get()->toBase();
        $savings = SavingsTransaction::whereBetween('reversed_at', $this->days($period))->with('account:id,account_no')->get()->toBase();
        $names = User::whereIn('id', $payments->pluck('reversed_by')->merge($savings->pluck('reversed_by'))->filter()->unique())->pluck('name', 'id');

        return $payments->map(fn (LoanRepayment $payment) => $this->paymentRow($payment, ($payment->reversal_reason ?: 'No reason').',', $names[$payment->reversed_by] ?? null))
            ->concat($savings->map(fn (SavingsTransaction $move) => $this->row($move->account?->account_no ?? 'Savings', str_replace('_', ' ', $move->type).': '.($move->reversal_reason ?: 'no reason'), $names[$move->reversed_by] ?? null, $move->reversed_at, (float) $move->amount, route('savings.show', $move->savings_account_id))))->values();
    }

    /** @return Collection<int, Row> */
    private function expensesTwice(ReportPeriod $period): Collection
    {
        return Expense::whereNull('reversed_at')->whereDate('expense_date', '>=', $period->start)->whereDate('expense_date', '<=', $period->end)->orderBy('expense_date')->get()->toBase()
            ->groupBy(fn (Expense $expense) => $expense->amount.'|'.mb_strtolower(trim($expense->payee ?: (string) $expense->description)))
            ->flatMap(function (Collection $same): array {
                $rows = [];
                foreach ($same->slice(1) as $place => $expense) {
                    $before = $same[$place - 1];
                    if (CarbonImmutable::parse($before->expense_date)->diffInDays(CarbonImmutable::parse($expense->expense_date)) <= 7) {
                        $rows[] = $this->row($expense->payee ?: 'Expense', $expense->description.'. Also paid on '.CarbonImmutable::parse($before->expense_date)->format('d M Y'), null, $expense->expense_date, (float) $expense->amount, $expense->journal_id ? route('accounting.journals.show', $expense->journal_id) : route('accounting.expenses'));
                    }
                }

                return $rows;
            })->values();
    }

    /** @return Collection<int, Row> */
    private function givenUp(ReportPeriod $period): Collection
    {
        $loans = Loan::whereBetween('written_off_at', $this->days($period))->with('client')->get()->toBase();
        $waived = LoanAdjustment::whereIn('kind', ['waiver', 'chargeback'])->whereNull('cancelled_at')->whereDate('happened_on', '>=', $period->start)->whereDate('happened_on', '<=', $period->end)->with('loan')->get()->toBase()->filter(fn (LoanAdjustment $change) => $change->loan !== null);
        $names = User::whereIn('id', $loans->pluck('written_off_by')->merge($waived->pluck('created_by'))->filter()->unique())->pluck('name', 'id');

        return $loans->map(fn (Loan $loan) => $this->row($loan->loan_no, ($loan->client?->full_name ?? 'A client').'. Written off: '.($loan->write_off_reason ?: 'no reason'), $names[$loan->written_off_by] ?? null, $loan->written_off_at, (float) $loan->written_off_amount, route('loans.show', $loan->id)))
            ->concat($waived->map(fn (LoanAdjustment $change) => $this->row($change->loan->loan_no, LoanAdjustment::NAMES[$change->kind].': '.($change->reason ?: 'no reason'), $names[$change->created_by] ?? null, $change->happened_on, (float) $change->amount, route('loans.show', $change->loan_id))))
            ->sortByDesc('amount')->values();
    }

    /** @return Collection<int, Row> */
    private function oldRates(int $institutionId): Collection
    {
        $positions = app(Currencies::class)->positions($institutionId);
        $old = $positions->filter(fn (array $one) => ($one['loans'] || $one['held']) && (! $one['rate'] || $one['rate']->starts_on->lt(today()->subDays(Currencies::OLD_AFTER))))
            ->map(fn (array $one, string $currency) => $this->row($currency, $one['rate'] ? 'The last rate is '.number_format($one['rate']->rate, 2) : 'There is no rate', null, $one['rate']?->starts_on, null, route('accounting.currencies')))->values()->toBase();

        return $old->concat(Loan::where('currency', '!=', Currencies::HOME)->whereIn('status', ['Disbursed', 'Active'])->with('client')->get()->toBase()
            ->filter(fn (Loan $loan) => abs((float) $loan->fx_rate - ($positions[$loan->currency]['rate']?->rate ?? 0)) >= 0.0001)->map(fn (Loan $loan) => $this->loanRow($loan, 'Counted at '.number_format((float) $loan->fx_rate, 2), null))->values());
    }

    private function powers(int $institutionId): Collection
    {
        return User::where('institution_id', $institutionId)->where('is_active', true)->with('roles.permissions')->get()->toBase()->map(function (User $user): ?array {
            $can = Abilities::of($user);
            $both = fn (string $one, string $other): bool => in_array($one, $can, true) && in_array($other, $can, true);
            $ways = array_filter([$both('loans.approve', 'loans.disburse') ? 'approves loans and pays them out' : null, $both('accounting.manage', 'loans.repay') ? 'receives money and writes the books' : null, $both('ins.claims_approve', 'ins.cash') ? 'approves claims and pays them' : null]);

            return $ways ? $this->row($user->name, ucfirst(implode(', ', $ways)).($user->two_factor_confirmed_at ? '' : '. No two-step sign-in'), $user->name, null, null, null) : null;
        })->filter()->values();
    }
}
