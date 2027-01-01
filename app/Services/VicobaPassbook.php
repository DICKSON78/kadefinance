<?php

namespace App\Services;

use App\Models\VicobaFine;
use App\Models\VicobaFundLedger;
use App\Models\VicobaLoan;
use App\Models\VicobaMember;
use App\Models\VicobaShareMove;
use App\Models\VicobaShareOutLine;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Everything that happened to one member in one cycle, at meetings and between them, in the order of the days. Names stand as :name, so that the words can be translated. */
class VicobaPassbook
{
    private const WORDS = [
        'Share' => 'Shares bought', 'Social_Fund' => 'Social fund', 'Fine' => 'Fine paid', 'Loan_Given' => 'Loan received', 'Loan_Returned' => 'Loan repaid', 'Loan_Recovered' => 'Paid of a loan written off',
        'Share_Withdrawn' => 'Shares paid back', 'Share_Used' => 'Shares used for debts', 'Social_Fund_Out' => 'Help from the social fund', 'Share_Out' => 'Share-out', 'Social_Share' => 'Part of the social fund',
    ];

    /**
     * @return array{cycle: int, cycles: list<int>, rows: Collection<int, array{day: CarbonInterface, what: string, name: ?string, note: ?string, in: float, out: float, shares: float}>, totals: array<string, float>, loans: Collection<int, VicobaLoan>, fines: Collection<int, VicobaFine>, shareOut: ?VicobaShareOutLine}
     */
    public function of(VicobaMember $member, ?int $cycle = null): array
    {
        $now = (int) $member->group->cycle_number;
        $cycles = VicobaFundLedger::where('member_id', $member->id)->distinct()->pluck('cycle_number')->push($now)->map(fn ($one) => (int) $one)->unique()->sortDesc()->values();
        $cycle = $cycles->contains($cycle) ? $cycle : $now;
        $entries = VicobaFundLedger::where('member_id', $member->id)->where('cycle_number', $cycle)->with('meeting:id,meeting_no')->orderBy('happened_on')->orderBy('id')->get();
        $shareOut = VicobaShareOutLine::where('member_id', $member->id)->whereHas('shareOut', fn ($query) => $query->where('cycle_number', $cycle))->with('shareOut')->first();

        $rows = $entries->map(function (VicobaFundLedger $entry): array {
            $fromShares = $entry->category === VicobaMoney::NO_CASH;
            $amount = (float) $entry->amount;

            return ['day' => $entry->happened_on, 'at' => $entry->type === 'Share_Out' ? PHP_INT_MAX : $entry->id, 'what' => self::WORDS[$entry->type] ?? str_replace('_', ' ', $entry->type),
                'note' => $fromShares && $entry->type !== 'Share_Used' ? 'Paid with shares' : ($entry->meeting?->meeting_no ?? $entry->reference), 'type' => $entry->type, 'name' => null,
                'in' => $entry->direction === 'in' && ! $fromShares ? $amount : 0.0, 'out' => $entry->direction === 'out' && ! $fromShares ? $amount : 0.0,
                'change' => $entry->type === 'Share' ? $amount : 0.0];
        });
        // Shares that left or came without money, or for more shares than the money paid, are read from the moves.
        $moves = VicobaShareMove::where('cycle_number', $cycle)->where(fn ($query) => $query->where('member_id', $member->id)->orWhere('to_member_id', $member->id))->with(['member.client', 'receiver.client'])->orderBy('id')->get();
        foreach ($moves as $move) {
            $isMine = $move->member_id === $member->id;
            $rows->push(['day' => $move->moved_on, 'at' => PHP_INT_MAX - 1, 'type' => 'Move', 'in' => 0.0, 'out' => 0.0, 'name' => $isMine ? $move->receiver?->name : $move->member?->name, 'change' => $isMine ? -(float) $move->amount : (float) $move->amount,
                'what' => match (true) {
                    $move->type === 'Withdrawn' => 'Shares given up', $move->type === 'Used' => 'Shares taken for debts', $isMine => 'Shares given to :name', default => 'Shares received from :name'
                }, 'note' => $move->loss > 0 ? 'Loss of the group: '.number_format((float) $move->loss) : $move->reason]);
        }

        $held = 0.0;
        $rows = $rows->reject(fn (array $row) => $row['type'] === 'Share_Used')->sortBy([['day', 'asc'], ['at', 'asc']])->values()->map(function (array $row) use (&$held): array {
            $held = $row['type'] === 'Share_Out' ? 0.0 : round($held + $row['change'], 2);

            return ['shares' => $held] + $row;
        });
        $sum = fn (string $type): float => (float) $entries->where('type', $type)->sum('amount');

        return [
            'cycle' => $cycle, 'cycles' => $cycles->all(), 'rows' => $rows->reverse()->values(), 'shareOut' => $shareOut,
            'totals' => ['in' => (float) $rows->sum('in'), 'out' => (float) $rows->sum('out'), 'shares' => $sum('Share'), 'social' => $sum('Social_Fund'), 'fines' => $sum('Fine')],
            'loans' => VicobaLoan::where('member_id', $member->id)->with('repayments')->latest('id')->get(),
            'fines' => VicobaFine::where('member_id', $member->id)->latest('fined_on')->latest('id')->get(),
        ];
    }
}
