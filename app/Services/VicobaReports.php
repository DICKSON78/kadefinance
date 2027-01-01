<?php

namespace App\Services;

use App\Models\Group;
use App\Models\VicobaAttendance;
use App\Models\VicobaFundLedger;
use App\Models\VicobaLoan;
use App\Models\VicobaMeeting;
use App\Models\VicobaShareMove;
use App\Models\VicobaShareOut;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The quarterly report a community microfinance group sends to the Bank of Tanzania or its council:
 * Third Schedule of the Microfinance (Community Microfinance Groups) Regulations, 2019 (GN 678), regulation 21.
 */
class VicobaReports
{
    /** @return array<string, mixed> */
    public function quarter(Group $group, CarbonImmutable $start): array
    {
        $start = $start->startOfQuarter();
        $end = $start->endOfQuarter();
        // Those who were members on the last day of the quarter, whoever came or left since.
        $last = $end->min(CarbonImmutable::today()->endOfDay());
        $members = $group->vicobaMembers()->with('client')->get()->filter(fn ($member) => ($member->joined_at ?? $member->created_at)?->lte($last) !== false
            && ($member->left_at ? $member->left_at->gt($last) : (bool) $member->is_active));
        $loans = VicobaLoan::where('group_id', $group->id)->whereDate('disbursed_at', '<=', $end)->with(['client', 'repayments' => fn ($query) => $query->whereDate('paid_at', '<=', $end)])->get();
        $byGender = $loans->groupBy(fn (VicobaLoan $loan) => $loan->client?->gender === 'Female' ? 'Females' : 'Males');
        $meetings = VicobaMeeting::where('group_id', $group->id)->whereDate('meeting_date', '>=', $start)->whereDate('meeting_date', '<=', $end)->orderBy('meeting_date')->get();

        return [
            'group' => $group, 'start' => $start, 'end' => $end,
            'members' => ['total' => $members->count(), 'Males' => $members->filter(fn ($member) => $member->client?->gender === 'Male')->count(), 'Females' => $members->filter(fn ($member) => $member->client?->gender === 'Female')->count()],
            'numbers' => collect(['Males', 'Females'])->mapWithKeys(fn (string $who) => [$who => $this->numbers($byGender->get($who, collect()), $start, $end)])->all(),
            'values' => collect(['Males', 'Females'])->mapWithKeys(fn (string $who) => [$who => $this->values($byGender->get($who, collect()), $start, $end)])->all(),
            ...$this->money($group, $loans, $start, $end),
            'meetings' => $meetings,
            'attendance' => VicobaAttendance::whereIn('meeting_id', $meetings->modelKeys())->get()->countBy('status'),
        ];
    }

    /** @return array{0: int, 1: int, 2: int} Open before the quarter, given in it, open at its end. */
    private function numbers(Collection $loans, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $closedBy = fn (VicobaLoan $loan, CarbonImmutable $day): bool => $loan->status !== 'Open' && $this->closedOn($loan)?->lte($day);

        return [
            $loans->filter(fn (VicobaLoan $loan) => $loan->disbursed_at->lt($start) && ! $closedBy($loan, $start->subDay()->endOfDay()))->count(),
            $loans->filter(fn (VicobaLoan $loan) => $loan->disbursed_at->gte($start))->count(),
            $loans->reject(fn (VicobaLoan $loan) => $closedBy($loan, $end))->count(),
        ];
    }

    /** A loan ends on the day of its last payment, which may be typed in later. */
    private function closedOn(VicobaLoan $loan): ?CarbonImmutable
    {
        $day = $loan->status === 'Written_Off' ? $loan->closed_at : ($loan->repayments->max('paid_at') ?? $loan->closed_at);

        return $day ? CarbonImmutable::parse($day) : null;
    }

    /** @return array{0: float, 1: float, 2: float, 3: float, 4: float} Principal: before, given, repaid, written off, left. */
    private function values(Collection $loans, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $before = $given = $repaid = $lost = 0.0;
        foreach ($loans as $loan) {
            $paidBefore = $this->principal($loan->repayments->filter(fn ($payment) => $payment->paid_at->lt($start)));
            $paidNow = $this->principal($loan->repayments->filter(fn ($payment) => $payment->paid_at->gte($start)));
            $lostNow = $this->lost($loan, $start, $end);
            $lostBefore = $this->lost($loan, null, $start->subDay()->endOfDay());
            $old = $loan->disbursed_at->lt($start);
            $before += $old ? (float) $loan->principal - $paidBefore - $lostBefore : 0;
            $given += $old ? 0 : (float) $loan->principal;
            $repaid += $paidNow + ($old ? 0 : $paidBefore);
            $lost += $lostNow;
        }

        return array_map(fn (float $amount) => round($amount, 2), [$before, $given, $repaid, $lost, $before + $given - $repaid - $lost]);
    }

    private function principal(Collection $payments): float
    {
        return (float) $payments->sum('amount') - (float) $payments->sum('interest');
    }

    private function lost(VicobaLoan $loan, ?CarbonImmutable $from, CarbonImmutable $to): float
    {
        return $loan->status === 'Written_Off' && $loan->closed_at->lte($to) && (! $from || $loan->closed_at->gte($from))
            ? (float) $loan->principal - $this->principal($loan->repayments) : 0.0;
    }

    /** @return array{contributions: array<string, array{0: float, 1: float, 2: float}>, earnings: array<string, array{0: float, 1: float, 2: float}>} */
    private function money(Group $group, Collection $loans, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $ledger = VicobaFundLedger::where('group_id', $group->id)->whereDate('happened_on', '<=', $end)->get();
        $shareOuts = VicobaShareOut::where('group_id', $group->id)->whereDate('shared_on', '<=', $end)->get();
        $signed = fn (Collection $rows): float => (float) $rows->sum(fn (VicobaFundLedger $row) => $row->direction === 'in' ? $row->amount : -$row->amount);

        // Each line as it stood before the quarter, what changed in it, and how it ended.
        $moves = VicobaShareMove::where('group_id', $group->id)->where('loss', '>', 0)->whereDate('moved_on', '<=', $end)->get();
        $ofFund = $loans->where('fund', 'loan_fund');
        $line = function (callable $sum) use ($start, $end, $ledger, $shareOuts, $ofFund, $moves): array {
            $part = fn (bool $old) => round($sum(
                $ledger->filter(fn ($row) => $row->happened_on->lt($start) === $old),
                $shareOuts->filter(fn ($row) => $row->shared_on->lt($start) === $old),
                $ofFund->flatMap->repayments->filter(fn ($row) => $row->paid_at->lt($start) === $old),
                $ofFund->sum(fn (VicobaLoan $loan) => $old ? $this->lost($loan, null, $start->subDay()->endOfDay()) : $this->lost($loan, $start, $end)),
                // What those who took shares out before the end left behind as their part of a loss.
                (float) $moves->filter(fn ($row) => $row->moved_on->lt($start) === $old)->sum('loss'),
            ), 2);
            [$before, $during] = [$part(true), $part(false)];

            return [$before, $during, round($before + $during, 2)];
        };
        $of = fn (Collection $rows, array $categories, string $direction) => $rows->where('type', 'Adjustment')->where('fund', 'loan_fund')->where('direction', $direction)->whereIn('category', $categories);
        $otherIn = fn (Collection $rows) => $rows->where('type', 'Adjustment')->where('fund', 'loan_fund')->where('direction', 'in')->whereNotIn('category', ['Income of the group’s business', 'Grant or gift', ...VicobaMoney::BORROWING]);
        $otherOut = fn (Collection $rows) => $rows->where('type', 'Adjustment')->where('fund', 'loan_fund')->where('direction', 'out')->whereNotIn('category', VicobaMoney::BORROWING);

        $contributions = [
            'Members subscriptions' => $line(fn ($rows, $outs, $payments, $lost, $left) => $signed($rows->whereIn('type', ['Share', 'Share_Withdrawn', 'Share_Used'])) - $left - $outs->sum(fn ($one) => $one->shares - $one->used_for_debts)),
            'Other contributions' => $line(fn ($rows) => $signed($rows->where('fund', 'social_fund'))),
        ];
        $borrowed = $line(fn ($rows) => $signed($rows->whereIn('category', VicobaMoney::BORROWING)));

        $income = [
            'Interest income from loans' => $line(fn ($rows, $outs, $payments) => (float) $payments->sum('interest')),
            'Income from group’s economic activities' => $line(fn ($rows) => (float) $of($rows, ['Income of the group’s business'], 'in')->sum('amount')),
            'Grants' => $line(fn ($rows) => (float) $of($rows, ['Grant or gift'], 'in')->sum('amount')),
            'Fines, fees and other income' => $line(fn ($rows) => (float) $otherIn($rows)->sum('amount') + (float) $rows->whereIn('type', ['Fine', 'Loan_Recovered'])->where('fund', 'loan_fund')->sum('amount')),
        ];
        $spent = [
            'Distribution of surplus' => $line(fn ($rows, $outs, $payments, $lost, $left) => (float) $outs->sum('profit') - $left),
            'Other expenses' => $line(fn ($rows, $outs, $payments, $lost) => (float) $otherOut($rows)->sum('amount') + $lost),
        ];
        $add = fn (array $lines): array => array_map(fn (int $at) => round(array_sum(array_column($lines, $at)), 2), [0, 1, 2]);
        [$sub, $in, $out] = [$add($contributions), $add($income), $add($spent)];

        return [
            'contributions' => [...$contributions, 'Sub-total' => $sub, 'Borrowing by the group' => $borrowed, 'Total' => $add([$sub, $borrowed])],
            'earnings' => [...$income, 'Total income' => $in, ...$spent, 'Total expenses' => $out, 'Net earnings' => [round($in[0] - $out[0], 2), round($in[1] - $out[1], 2), round($in[2] - $out[2], 2)]],
        ];
    }
}
