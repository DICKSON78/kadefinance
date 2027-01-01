<?php

namespace App\Services;

use App\Models\VicobaFine;
use App\Models\VicobaFinePayment;
use App\Models\VicobaFundLedger;
use App\Models\VicobaMeeting;
use App\Models\VicobaMember;
use Carbon\CarbonInterface;

/** Fines of a group: a member owes one until it is paid or the group lets it go. The money itself is recorded by whoever calls this. */
class VicobaFines
{
    public function give(VicobaMember $member, string $reason, float $amount, CarbonInterface $date, ?VicobaMeeting $meeting, ?int $userId, ?string $note = null): VicobaFine
    {
        return VicobaFine::create([
            'institution_id' => $member->institution_id ?? $member->group->institution_id, 'group_id' => $member->group_id, 'member_id' => $member->id, 'meeting_id' => $meeting?->id,
            'reason' => $reason, 'amount' => $amount, 'status' => 'Open', 'fined_on' => $date, 'note' => $note, 'created_by' => $userId,
        ]);
    }

    /** The oldest fines are paid first. Money above what is owed is a new fine, given and paid at once. */
    public function pay(VicobaMember $member, float $amount, CarbonInterface $date, ?VicobaMeeting $meeting, ?int $userId): void
    {
        $left = $amount;
        foreach ($left > 0 ? VicobaFine::where('member_id', $member->id)->where('status', 'Open')->orderBy('id')->get() : [] as $fine) {
            $part = min($left, $fine->owed());
            if ($part <= 0) {
                break;
            }
            $this->settle($fine, $part, $date, $meeting);
            $left = round($left - $part, 2);
        }

        if ($left > 0) {
            $this->settle($this->give($member, 'Fine at the meeting', $left, $date, $meeting, $userId), $left, $date, $meeting);
        }
    }

    public function settle(VicobaFine $fine, float $amount, CarbonInterface $date, ?VicobaMeeting $meeting, ?int $ledgerId = null): void
    {
        VicobaFinePayment::create(['fine_id' => $fine->id, 'ledger_id' => $ledgerId, 'meeting_id' => $meeting?->id, 'amount' => $amount, 'paid_on' => $date]);
        $paid = round((float) $fine->paid + $amount, 2);
        $fine->update(['paid' => $paid, 'status' => $paid >= (float) $fine->amount ? 'Paid' : 'Open']);
    }

    /** Take back one payment made between meetings. */
    public function unsettle(VicobaFundLedger $entry): null
    {
        $payment = VicobaFinePayment::where('ledger_id', $entry->id)->with('fine')->first() ?? throw new \DomainException('This payment was written before payments could be taken back.');
        $payment->fine->update(['paid' => round((float) $payment->fine->paid - (float) $payment->amount, 2), 'status' => 'Open']);
        $payment->delete();

        return null;
    }

    /** Take back the fines given and paid at a meeting. */
    public function undo(VicobaMeeting $meeting): void
    {
        foreach (VicobaFinePayment::where('meeting_id', $meeting->id)->with('fine')->get() as $payment) {
            $payment->fine->update(['paid' => (float) $payment->fine->paid - (float) $payment->amount, 'status' => 'Open']);
            $payment->delete();
        }
        VicobaFine::where('meeting_id', $meeting->id)->delete();
    }
}
