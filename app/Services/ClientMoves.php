<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientMove;
use App\Models\Coa;
use App\Models\FixedDeposit;
use App\Models\JournalEntryLine;
use App\Models\Loan;
use App\Models\LoanOfficerChange;
use App\Models\RecurringDeposit;
use App\Models\SavingsAccount;
use App\Models\Scopes\BranchScope;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Loans that go to another officer, and clients who go to another branch with their loans, savings and books. */
class ClientMoves
{
    /** Loans that somebody still works on. */
    public const OPEN_LOANS = ['Pending', 'Approved_Level1', 'Approved', 'Disbursed', 'Active'];

    public function __construct(private JournalPoster $journals, private Till $till) {}

    /**
     * @param  Collection<int, Loan>  $loans
     * @return int How many loans changed hands.
     */
    public function giveLoans(Collection $loans, User $to, ?string $reason, int $userId): int
    {
        return DB::transaction(function () use ($loans, $to, $reason, $userId): int {
            $loans = $loans->filter(fn (Loan $loan) => $loan->loan_officer_id !== $to->id);
            foreach ($loans as $loan) {
                $this->changeOfficer($loan, $to->id, $reason, $userId);
            }

            return $loans->count();
        });
    }

    public function ask(Client $client, Branch $to, ?User $officer, ?string $reason, User $by): ClientMove
    {
        return DB::transaction(function () use ($client, $to, $officer, $reason, $by): ClientMove {
            Client::whereKey($client->id)->lockForUpdate()->first();
            if ($client->branch_id === $to->id) {
                throw new \DomainException($client->full_name.' is already at '.$to->name.'.');
            }
            if (ClientMove::where('client_id', $client->id)->where('status', ClientMove::WAITING)->exists()) {
                throw new \DomainException('A move of '.$client->full_name.' already waits for an answer.');
            }
            if ($client->groups()->where('is_vicoba', true)->wherePivot('is_active', true)->exists()) {
                throw new \DomainException($client->full_name.' is in a VICOBA group, and its fund belongs to this branch. Take them out of the group first.');
            }
            $move = ClientMove::create([
                'institution_id' => $client->institution_id, 'client_id' => $client->id, 'from_branch_id' => $client->branch_id, 'to_branch_id' => $to->id,
                'to_officer_id' => $officer?->id, 'reason' => $reason, 'status' => ClientMove::WAITING, 'asked_by' => $by->id,
            ]);
            AuditLog::record('MOVE', $client, $client->client_no, $client->full_name.' should go to '.$to->name.($reason ? ': '.$reason : ''));

            return $move;
        });
    }

    /** The other branch takes the client. From now on both the work and the books are there. */
    public function accept(ClientMove $move, User $by): void
    {
        DB::transaction(function () use ($move, $by): void {
            $this->decide($move, 'Accepted', $by, null);
            $client = $move->client;

            $loans = Loan::withoutGlobalScope(BranchScope::class)->where('client_id', $client->id)->where(fn ($query) => $query->whereNull('client_type')->orWhere('client_type', '!=', 'group'))->get();
            $this->moveBooks($move);
            foreach ($loans as $loan) {
                if ($move->to_officer_id && in_array($loan->status, self::OPEN_LOANS, true) && $loan->loan_officer_id !== $move->to_officer_id) {
                    $this->changeOfficer($loan, $move->to_officer_id, 'Moved to '.$move->toBranch->name, $by->id);
                }
                $loan->update(['branch_id' => $move->to_branch_id]);
            }
            foreach ([SavingsAccount::class, FixedDeposit::class, RecurringDeposit::class] as $model) {
                $model::withoutGlobalScope(BranchScope::class)->where('client_id', $client->id)->update(['branch_id' => $move->to_branch_id]);
            }
            $client->update(['branch_id' => $move->to_branch_id]);
            AuditLog::record('MOVE', $client, $client->client_no, $client->full_name.' went to '.$move->toBranch->name.', with '.$loans->count().' loan(s)');
        });
    }

    /** The other branch says no, or whoever asked takes it back. */
    public function refuse(ClientMove $move, User $by, ?string $note): void
    {
        DB::transaction(function () use ($move, $by, $note): void {
            $takenBack = $by->id === $move->asked_by;
            $this->decide($move, $takenBack ? 'Taken_Back' : 'Refused', $by, $note);
            AuditLog::record('MOVE', $move->client, $move->client->client_no, ($takenBack ? 'The move was taken back' : $move->toBranch->name.' did not take '.$move->client->full_name).($note ? ': '.$note : ''));
        });
    }

    /** Whether this person may answer: a director, or somebody who works where the client would go. Never whoever asked. */
    public function mayAnswer(ClientMove $move, User $user): bool
    {
        return $user->isAdministrator() || ($move->asked_by !== $user->id && $user->branch_id === $move->to_branch_id);
    }

    private function decide(ClientMove $move, string $status, User $by, ?string $note): void
    {
        $move->setRawAttributes(ClientMove::whereKey($move->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
        if ($move->status !== ClientMove::WAITING) {
            throw new \DomainException('This move was already answered.');
        }
        $move->update(['status' => $status, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
    }

    /** Loans, savings and what else is owed, as each old branch has them. Income, costs and cash stay where they happened. */
    private function moveBooks(ClientMove $move): void
    {
        $cash = [...$this->till->cashAccounts($move->institution_id), ...Coa::withoutGlobalScopes()->where('institution_id', $move->institution_id)->whereIn('code', ['1100', '1200', '1300', '1400'])->pluck('id')];
        $lines = JournalEntryLine::query()->toBase()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')->join('coas', 'coas.id', '=', 'journal_entry_lines.coa_id')
            ->where('journal_entries.institution_id', $move->institution_id)->where('journal_entries.status', 'Posted')->where('journal_entry_lines.client_id', $move->client_id)
            ->where(fn ($query) => $query->whereNull('journal_entries.branch_id')->orWhere('journal_entries.branch_id', '!=', $move->to_branch_id))
            ->whereIn('coas.type', ['Asset', 'Liability'])->whereNotIn('coas.id', $cash)->where('coas.code', '!=', JournalPoster::BETWEEN_BRANCHES)
            ->groupBy('journal_entries.branch_id', 'journal_entry_lines.loan_id', 'journal_entry_lines.coa_id')
            ->selectRaw('journal_entries.branch_id, journal_entry_lines.loan_id, journal_entry_lines.coa_id, SUM(journal_entry_lines.debit - journal_entry_lines.credit) as amount')->get();

        foreach ($lines->groupBy(fn ($line) => $line->branch_id.'|'.$line->loan_id) as $group) {
            $balances = $group->mapWithKeys(fn ($line) => [(int) $line->coa_id => round((float) $line->amount, 2)])->filter()->all();
            if ($balances === []) {
                continue;
            }
            $branch = $group->first()->branch_id;
            $loan = $group->first()->loan_id;
            $this->journals->post($this->journals->clientMoved($move, $branch, $loan, $balances, arrives: false), again: true);
            $this->journals->post($this->journals->clientMoved($move, $move->to_branch_id, $loan, $balances, arrives: true), again: true);
        }
    }

    private function changeOfficer(Loan $loan, int $to, ?string $reason, int $userId): void
    {
        LoanOfficerChange::create(['institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'from_id' => $loan->loan_officer_id, 'to_id' => $to, 'changed_on' => today()->toDateString(), 'reason' => $reason, 'created_by' => $userId]);
        $loan->update(['loan_officer_id' => $to]);
        $loan->collectionCase?->update(['assigned_to' => $to]);
        AuditLog::record('REASSIGN', $loan, $loan->loan_no, 'Loan officer changed'.($reason ? ': '.$reason : ''));
    }
}
