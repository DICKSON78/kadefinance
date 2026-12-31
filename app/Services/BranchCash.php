<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchTransfer;
use App\Models\JournalEntryLine;
use App\Models\User;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Cash that one branch sends to another. Two people sign for it: one who sends and one who counts. */
class BranchCash
{
    public function __construct(private JournalPoster $journals) {}

    public function send(Branch $from, Branch $to, float $amount, string $place, Carbon $date, ?string $note, User $by): BranchTransfer
    {
        return DB::transaction(function () use ($from, $to, $amount, $place, $date, $note, $by): BranchTransfer {
            Branch::whereKey($from->id)->lockForUpdate()->first();
            $transfer = BranchTransfer::create([
                'transfer_no' => 'BT-'.str_pad((string) ((BranchTransfer::withoutGlobalScopes()->max('id') ?? 0) + 1), 5, '0', STR_PAD_LEFT),
                'institution_id' => $from->institution_id, 'from_branch_id' => $from->id, 'to_branch_id' => $to->id, 'amount' => $amount,
                'sent_from' => $place, 'sent_on' => $date->toDateString(), 'status' => BranchTransfer::ON_THE_WAY, 'note' => $note, 'sent_by' => $by->id,
            ]);
            $this->journals->post($this->journals->branchTransfer($transfer, 'out', $by->id));
            AuditLog::record('SEND', $transfer, $transfer->transfer_no, 'TZS '.number_format($amount).' from '.$from->name.' to '.$to->name);

            return $transfer;
        });
    }

    public function receive(BranchTransfer $transfer, string $place, User $by): void
    {
        DB::transaction(function () use ($transfer, $place, $by): void {
            $this->ensureOnTheWay($transfer);
            if ($transfer->sent_by === $by->id) {
                throw new \DomainException('Somebody else has to count money that you sent.');
            }
            $transfer->update(['status' => 'Received', 'received_on' => today()->toDateString(), 'received_into' => $place, 'received_by' => $by->id]);
            $this->journals->post($this->journals->branchTransfer($transfer, 'in', $by->id));
            AuditLog::record('RECEIVE', $transfer, $transfer->transfer_no, 'TZS '.number_format($transfer->amount).' counted at '.$transfer->toBranch->name);
        });
    }

    /** The money never went, or came back: it is again where it was. */
    public function takeBack(BranchTransfer $transfer, User $by): void
    {
        DB::transaction(function () use ($transfer, $by): void {
            $this->ensureOnTheWay($transfer);
            $transfer->update(['status' => 'Taken_Back']);
            $this->journals->post($this->journals->branchTransfer($transfer, 'back', $by->id));
            AuditLog::record('REVERSE', $transfer, $transfer->transfer_no, 'TZS '.number_format($transfer->amount).' is back at '.$transfer->fromBranch->name);
        });
    }

    /** @return array<int, float> Branch => what it holds in cash, bank and mobile money, as the books say. */
    public function holdings(): array
    {
        return JournalEntryLine::query()->toBase()->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')->join('coas', 'coas.id', '=', 'journal_entry_lines.coa_id')
            ->whereIn('journal_entries.branch_id', Branch::pluck('id'))->where('journal_entries.status', 'Posted')->whereIn('coas.id', app(MoneyAccounts::class)->coaIds(Tenant::currentId()))
            ->groupBy('journal_entries.branch_id')->selectRaw('journal_entries.branch_id, SUM(journal_entry_lines.debit - journal_entry_lines.credit) as amount')
            ->pluck('amount', 'branch_id')->map(fn ($amount) => round((float) $amount, 2))->all();
    }

    private function ensureOnTheWay(BranchTransfer $transfer): void
    {
        $transfer->setRawAttributes(BranchTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
        if ($transfer->status !== BranchTransfer::ON_THE_WAY) {
            throw new \DomainException('This money is no longer on the way.');
        }
    }
}
