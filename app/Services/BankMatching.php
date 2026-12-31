<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BankMatch;
use App\Models\BankReconciliation;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\Coa;
use App\Models\Expense;
use App\Models\JournalEntryLine;
use App\Models\LoanRecovery;
use App\Models\LoanRepayment;
use App\Models\MoneyMove;
use App\Models\MoneySending;
use App\Models\User;
use App\Support\StatementFile;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sets the statement of the bank against our books, line by line. What agrees is joined, and what is left on
 * either side is money that somebody has to explain.
 */
class BankMatching
{
    /** A transfer can reach the bank a few days after it is written in the books. */
    private const DAYS = 5;

    public function __construct(private readonly JournalPoster $journals) {}

    /** @return array{statement: BankStatement, lines: int, known: int, matched: int} */
    public function import(int $institutionId, int $coaId, string $path, string $name, User $by): array
    {
        $rows = StatementFile::read($path);
        $mark = hash_file('sha256', $path);
        if (BankStatement::where('coa_id', $coaId)->where('fingerprint', $mark)->exists()) {
            throw new \DomainException('This same file was already brought in for this account.');
        }

        return DB::transaction(function () use ($institutionId, $coaId, $rows, $mark, $name, $by): array {
            Coa::whereKey($coaId)->lockForUpdate()->first();
            $days = array_column($rows, 'date');
            // Statements overlap. The same line is kept once, but two equal movements on one day in one file are two.
            $key = fn (string $day, float $amount, ?string $reference, ?string $description, ?float $balance): string => implode('|', [$day, number_format($amount, 2, '.', ''), $reference, $description, $balance === null ? '' : number_format($balance, 2, '.', '')]);
            $known = BankStatementLine::where('coa_id', $coaId)->whereDate('happened_on', '>=', min($days))->whereDate('happened_on', '<=', max($days))->get()
                ->countBy(fn (BankStatementLine $line) => $key($line->happened_on->toDateString(), $line->amount, $line->reference, $line->description, $line->balance))->all();

            // Some banks list the newest movement first.
            $last = $days[0] > end($days) ? $rows[0] : end($rows);
            $statement = BankStatement::create(['institution_id' => $institutionId, 'coa_id' => $coaId, 'name' => mb_substr($name, 0, 255), 'fingerprint' => $mark, 'starts_on' => min($days), 'ends_on' => max($days), 'closing_balance' => $last['balance'], 'created_by' => $by->id]);
            $skipped = 0;
            foreach ($rows as $row) {
                $same = $key($row['date'], $row['amount'], $row['reference'], $row['description'], $row['balance']);
                if (($known[$same] ?? 0) > 0) {
                    $known[$same]--;
                    $skipped++;

                    continue;
                }
                $statement->lines()->create(['institution_id' => $institutionId, 'coa_id' => $coaId, 'happened_on' => $row['date'], 'description' => $row['description'], 'reference' => $row['reference'], 'amount' => $row['amount'], 'balance' => $row['balance']]);
            }
            $matched = $this->matchAll($coaId);
            AuditLog::record('IMPORT', $statement, $statement->coa->code, 'Statement of '.$statement->coa->name.': '.$statement->name.', '.count($rows).' lines');

            return ['statement' => $statement, 'lines' => count($rows) - $skipped, 'known' => $skipped, 'matched' => $matched];
        });
    }

    /** Joins what clearly is the same movement: the same amount with the same reference, or the only one of that amount within a few days. */
    public function matchAll(int $coaId): int
    {
        $bank = $this->open($coaId)->orderBy('happened_on')->get();
        if ($bank->isEmpty()) {
            return 0;
        }
        $books = $this->unmatchedBooks($coaId, $bank->min('happened_on')->subDays(self::DAYS), $bank->max('happened_on')->addDays(self::DAYS));
        $references = $this->references($books);
        $books = $books->keyBy('id');
        $done = 0;
        $take = function (BankStatementLine $line, JournalEntryLine $book) use (&$books, &$done, $bank): void {
            BankMatch::create(['institution_id' => $line->institution_id, 'bank_statement_line_id' => $line->id, 'journal_entry_line_id' => $book->id]);
            $books->forget($book->id);
            $bank->forget($bank->search(fn (BankStatementLine $one) => $one->is($line)));
            $done++;
        };
        $cents = fn (float $amount): int => (int) round($amount * 100);
        $of = fn (JournalEntryLine $book): int => $cents($book->moved());

        foreach ($bank->all() as $line) {
            $written = mb_strtoupper($line->reference.' '.$line->description);
            $same = $books->filter(fn (JournalEntryLine $book) => $of($book) === $cents($line->amount) && ($reference = $references[$book->id] ?? null) && mb_strlen($reference) >= 4 && str_contains($written, $reference));
            if ($same->count() === 1) {
                $take($line, $same->first());
            }
        }
        foreach ($bank->all() as $line) {
            $near = fn (Carbon $day): bool => abs($day->diffInDays($line->happened_on)) <= self::DAYS;
            $same = $books->filter(fn (JournalEntryLine $book) => $of($book) === $cents($line->amount) && $near($book->journal->entry_date));
            $rivals = $bank->filter(fn (BankStatementLine $other) => ! $other->is($line) && $cents($other->amount) === $cents($line->amount) && abs($other->happened_on->diffInDays($line->happened_on)) <= 2 * self::DAYS);
            // Two of the same amount could be each other's; a person decides those.
            if ($same->count() === 1 && $rivals->isEmpty()) {
                $take($line, $same->first());
            }
        }

        return $done;
    }

    /** @param  list<int>  $bookLines  Together they must be the amount on the statement. */
    public function match(BankStatementLine $line, array $bookLines, User $by): void
    {
        DB::transaction(function () use ($line, $bookLines, $by): void {
            $line = $this->lockOpen($line);
            $books = JournalEntryLine::where('coa_id', $line->coa_id)->whereIn('id', $bookLines)->whereHas('journal', fn (Builder $query) => $query->where('status', 'Posted'))->lockForUpdate()->get();
            if ($books->count() !== count(array_unique($bookLines)) || BankMatch::whereIn('journal_entry_line_id', $bookLines)->exists()) {
                throw new \DomainException('One of these entries was already joined to another line.');
            }
            $sum = round((float) $books->sum(fn (JournalEntryLine $book) => $book->moved()), 2);
            if (abs($sum - $line->amount) >= 0.01) {
                throw new \DomainException('The entries make TZS '.number_format($sum, 2).' and the bank says TZS '.number_format($line->amount, 2).'.');
            }
            $books->each(fn (JournalEntryLine $book) => BankMatch::create(['institution_id' => $line->institution_id, 'bank_statement_line_id' => $line->id, 'journal_entry_line_id' => $book->id, 'matched_by' => $by->id]));
            AuditLog::record('MATCH', $line, $line->reference, 'Joined by hand: TZS '.number_format($line->amount, 2).' of '.$line->happened_on->format('d M Y').' with '.$books->count().' in the books');
        });
    }

    /** Writes in the books what only the bank knew: its charges, its interest, or money somebody has to be asked about. */
    public function write(BankStatementLine $line, int $otherAccount, string $note, User $by): void
    {
        DB::transaction(function () use ($line, $otherAccount, $note, $by): void {
            $line = $this->lockOpen($line);
            $this->journals->post($this->journals->bankLine($line, $otherAccount, $note, $by->id), again: true);
            $book = JournalEntryLine::where('coa_id', $line->coa_id)->whereHas('journal', fn (Builder $query) => $query->where('reference_type', 'bank_line')->where('reference_id', $line->id))->latest('id')->firstOrFail();
            BankMatch::create(['institution_id' => $line->institution_id, 'bank_statement_line_id' => $line->id, 'journal_entry_line_id' => $book->id, 'matched_by' => $by->id]);
            AuditLog::record('CREATE', $line, $line->reference, 'Written from the statement: TZS '.number_format($line->amount, 2).', '.$note);
        });
    }

    public function unmatch(BankStatementLine $line, User $by): void
    {
        DB::transaction(function () use ($line): void {
            $ids = BankMatch::where('bank_statement_line_id', $line->id)->pluck('journal_entry_line_id');
            if (BankReconciliation::where('coa_id', $line->coa_id)->where('reconciled', true)->get()->contains(fn (BankReconciliation $done) => $ids->intersect($done->transactions ?? [])->isNotEmpty())) {
                throw new \DomainException('This is part of a finished reconciliation.');
            }
            BankMatch::where('bank_statement_line_id', $line->id)->delete();
            AuditLog::record('UPDATE', $line, $line->reference, 'Taken apart: TZS '.number_format($line->amount, 2).' of '.$line->happened_on->format('d M Y'));
        });
    }

    /** @return Builder<BankStatementLine> Lines of the bank that nothing in the books explains. */
    public function open(?int $coaId = null): Builder
    {
        return BankStatementLine::query()->when($coaId, fn (Builder $query) => $query->where('coa_id', $coaId))->whereDoesntHave('matches');
    }

    private function lockOpen(BankStatementLine $line): BankStatementLine
    {
        $line = BankStatementLine::whereKey($line->id)->lockForUpdate()->firstOrFail();
        if ($line->matches()->exists()) {
            throw new \DomainException('This line is already explained.');
        }

        return $line;
    }

    /** @return Collection<int, JournalEntryLine> Lines of the books that no statement showed yet. */
    public function unmatchedBooks(int $coaId, \DateTimeInterface $from, \DateTimeInterface $to): Collection
    {
        return JournalEntryLine::with('journal')->where('coa_id', $coaId)
            ->whereHas('journal', fn (Builder $query) => $query->where('status', 'Posted')->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to))
            // A new exchange rate moves no money that a bank could see.
            ->where(fn (Builder $query) => $query->whereNull('fx_amount')->orWhere('fx_amount', '!=', 0))
            ->whereNotIn('id', BankMatch::query()->select('journal_entry_line_id'))->get();
    }

    /**
     * The reference of the bank or network that was written with each movement.
     *
     * @param  Collection<int, JournalEntryLine>  $books
     * @return array<int, string>
     */
    public function references(Collection $books): array
    {
        $ids = $books->groupBy('journal.reference_type')->map(fn (Collection $lines) => $lines->pluck('journal.reference_id')->unique()->all());
        $found = [
            'loan_repayment' => LoanRepayment::whereIn('id', $ids['loan_repayment'] ?? [])->pluck('reference', 'id'),
            'loan_recovery' => LoanRecovery::whereIn('id', $ids['loan_recovery'] ?? [])->pluck('reference', 'id'),
            'loan_disbursement' => MoneySending::whereIn('loan_id', $ids['loan_disbursement'] ?? [])->whereNull('loan_adjustment_id')->pluck('reference', 'loan_id'),
            'loan_adjustment' => MoneySending::whereIn('loan_adjustment_id', $ids['loan_adjustment'] ?? [])->pluck('reference', 'loan_adjustment_id'),
            'money_move' => MoneyMove::whereIn('id', $ids['money_move'] ?? [])->pluck('reference', 'id'),
            'expense' => Expense::whereIn('id', $ids['expense'] ?? [])->pluck('reference_no', 'id'),
        ];

        return $books->mapWithKeys(fn (JournalEntryLine $book) => [$book->id => mb_strtoupper(trim((string) ($found[$book->journal->reference_type][$book->journal->reference_id] ?? '')))])->filter()->all();
    }
}
