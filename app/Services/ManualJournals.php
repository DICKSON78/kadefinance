<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BankMatch;
use App\Models\BankReconciliation;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Journals people write themselves: a draft first, posted by somebody else, and voided with a reason. */
class ManualJournals
{
    public function __construct(private readonly MoneyAccounts $money, private readonly ControlAccounts $control, private readonly Approvals $approvals) {}

    /**
     * @param  array{entry_date: string, description: string, branch_id?: int|string|null}  $facts
     * @param  Collection<int, array{coa_id: int|string, debit: float, credit: float, memo?: ?string}>  $lines
     */
    public function write(JournalEntry $journal, array $facts, Collection $lines): JournalEntry
    {
        $debit = round($lines->sum('debit'), 2);
        $credit = round($lines->sum('credit'), 2);
        if ($debit !== $credit) {
            throw ValidationException::withMessages(['general' => 'Debit (TZS '.number_format($debit, 2).') does not match Credit (TZS '.number_format($credit, 2).')']);
        }
        $lines = $lines->filter(fn (array $line) => $line['debit'] > 0 || $line['credit'] > 0);
        if ($lines->contains(fn (array $line) => $line['debit'] > 0 && $line['credit'] > 0)) {
            throw ValidationException::withMessages(['general' => 'A line is either a debit or a credit, not both.']);
        }
        if ($lines->count() < 2) {
            throw ValidationException::withMessages(['general' => 'An entry must have at least 2 lines.']);
        }

        return DB::transaction(function () use ($journal, $facts, $lines): JournalEntry {
            $isNew = ! $journal->exists;
            if (! $isNew) {
                // Someone may have posted it while this form was open.
                self::ensureOwnDraft(JournalEntry::lockForUpdate()->findOrFail($journal->id));
                $journal->lines()->delete();
            }
            $journal->fill(['entry_date' => $facts['entry_date'], 'description' => $facts['description'], 'branch_id' => $facts['branch_id'] ?? null])->save();
            $this->control->ensureFree((int) $journal->institution_id, $lines->pluck('coa_id'));
            $lines->each(fn (array $line) => $journal->lines()->create($line));
            AuditLog::record($isNew ? 'CREATE' : 'UPDATE', $journal, $journal->journal_no, ($isNew ? 'Journal written: ' : 'Draft journal changed: ').$journal->description.', TZS '.number_format($lines->sum('debit'), 2));

            return $journal;
        });
    }

    /** What reached the books is voided, and what the system wrote is corrected where it came from. */
    public static function ensureOwnDraft(JournalEntry $journal): void
    {
        abort_unless($journal->status === 'Draft' && $journal->reference_type === null, 403, 'Only a draft you wrote can be changed.');
    }

    public function post(JournalEntry $journal, User $by): void
    {
        DB::transaction(function () use ($journal, $by): void {
            $journal = JournalEntry::whereKey($journal->id)->lockForUpdate()->firstOrFail();
            abort_unless($journal->status === 'Draft', 403, 'The journal entry must be in Draft status.');
            // Once a second person agreed to the posting, two people have seen it.
            $alone = $journal->created_by === $by->id && ! $this->approvals->isRunning();
            if ($alone && $this->someoneElse($by, (int) $journal->institution_id)) {
                throw new \DomainException('You wrote this journal yourself. Somebody else has to look at it and post it.');
            }
            if ($journal->reference_type === null) {
                $this->control->ensureFree((int) $journal->institution_id, $journal->lines->pluck('coa_id'));
            }
            $this->money->ensureCovers((int) $journal->institution_id, $journal->reference_type, $this->change($journal), $journal->entry_date->toDateString());
            $journal->update(['status' => 'Posted', 'approved_by' => $by->id, 'approved_at' => now()]);
            AuditLog::record('POST', $journal, $journal->journal_no, 'Journal posted'.($alone ? ' by the person who wrote it, for nobody else here can' : '').': '.$journal->description);
        });
    }

    public function void(JournalEntry $journal, string $reason, User $by): void
    {
        DB::transaction(function () use ($journal, $reason, $by): void {
            $journal = JournalEntry::whereKey($journal->id)->lockForUpdate()->firstOrFail();
            abort_unless($journal->status === 'Posted', 403, 'The journal must be posted before it can be voided.');
            if (in_array($journal->reference_type, JournalPoster::AUTOMATIC_TYPES, true)) {
                throw new \DomainException('This journal was posted by a loan or deposit movement. Correct that movement (for a repayment, reverse it on the loan page) so that both records stay equal.');
            }
            $this->ensureNotReconciled($journal);
            // Without it the money it brought in is gone too, so what was paid out since must still be covered.
            $this->money->ensureCovers((int) $journal->institution_id, 'journal_void', array_map(fn (float $amount) => -$amount, $this->change($journal)), $journal->entry_date->toDateString());

            $journal->update(['status' => 'Voided', 'voided_by' => $by->id, 'voided_at' => now(), 'void_reason' => $reason]);
            AuditLog::record('VOID', $journal, $journal->journal_no, 'Journal voided: '.$journal->description.'. Reason: '.$reason);
        });
    }

    private function ensureNotReconciled(JournalEntry $journal): void
    {
        $lines = $journal->lines->pluck('id');
        $done = BankReconciliation::whereIn('coa_id', $journal->lines->pluck('coa_id')->unique())->where('reconciled', true)->get()
            ->first(fn (BankReconciliation $one) => $lines->intersect($one->transactions ?? [])->isNotEmpty());
        if ($done) {
            throw new \DomainException('The bank already agreed with this entry in the reconciliation up to '.$done->ended_at->format('d M Y').'. Write a new journal that corrects it instead.');
        }
        if (BankMatch::whereIn('journal_entry_line_id', $lines)->exists()) {
            throw new \DomainException('This entry is joined to a line of the bank statement. Take them apart at Bank Reconciliation first.');
        }
    }

    /** @return array<int, float> Account => debit less credit. */
    private function change(JournalEntry $journal): array
    {
        return $journal->lines->groupBy('coa_id')->map(fn (Collection $lines) => round((float) $lines->sum('debit') - (float) $lines->sum('credit'), 2))->all();
    }

    private function someoneElse(User $writer, int $institutionId): bool
    {
        return User::where('institution_id', $institutionId)->where('is_active', true)->whereKeyNot($writer->id)->with('roles')->get()
            ->contains(fn (User $user) => ! $user->isAuditor() && Gate::forUser($user)->allows('accounting.manage'));
    }
}
