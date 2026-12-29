<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Group;
use App\Models\VicobaFine;
use App\Models\VicobaLoan;
use App\Models\VicobaMember;
use App\Models\VicobaShareOut;
use Illuminate\Support\Collection;

/**
 * The end of a cycle. The cash of the loan fund is divided by the shares, so each share gets back what was
 * paid for it and its part of the profit (or loss). Shares used to clear a debt earn nothing. The social fund stays.
 */
class VicobaShareOuts
{
    public function __construct(private VicobaMoney $money, private JournalPoster $journals) {}

    /**
     * What each member would get now, if debts are taken from their shares.
     *
     * @return array{rows: Collection<int, array{member: VicobaMember, shares: float, debts: float, left: float, profit: float, paid: float}>, shares: float, debts: float, fund: float, profit: float, paid: float, per: float, stops: list<string>}
     */
    public function preview(Group $group): array
    {
        $members = $group->vicobaMembers()->with('client')->orderBy('id')->get();
        $loans = VicobaLoan::where('group_id', $group->id)->where('status', 'Open')->get()->groupBy('member_id');
        $fines = VicobaFine::where('group_id', $group->id)->where('status', 'Open')->get()->groupBy('member_id');
        $stops = [];
        $finesMoved = 0.0;

        $rows = $members->map(function (VicobaMember $member) use ($loans, $fines, $group, &$stops, &$finesMoved): array {
            $fine = $fines->get($member->id, collect())->sum(fn (VicobaFine $one) => $one->owed());
            $debts = round((float) $loans->get($member->id, collect())->sum('balance') + $fine, 2);
            $shares = (float) $member->share_capital;
            if ($debts > $shares) {
                $stops[] = $member->name.' owes TZS '.number_format($debts).', more than their shares of TZS '.number_format($shares).'. Collect the difference or write the loan off.';
            }
            $finesMoved += $group->config['fines_to'] === 'social_fund' ? $fine : 0;

            return ['member' => $member, 'shares' => $shares, 'debts' => $debts, 'left' => max(0.0, round($shares - $debts, 2))];
        })->filter(fn (array $row) => $row['shares'] > 0 || $row['debts'] > 0)->values();

        $fund = round((float) $group->loan_fund - $finesMoved, 2);
        $left = round((float) $rows->sum('left'), 2);
        if ((float) $group->borrowed > 0) {
            $stops[] = 'The group still owes its lenders TZS '.number_format((float) $group->borrowed).'. Pay them back first.';
        }
        if ($fund > 0 && $left <= 0) {
            $stops[] = 'No member holds shares, so there is nobody to share the fund with.';
        }
        if ($loans->isEmpty() && $group->outstanding_internal_loans > 0) {
            $stops[] = 'Internal loans of TZS '.number_format($group->outstanding_internal_loans).' are still outstanding. Collect repayments first.';
        }
        if ($fund > $group->box_money) {
            $stops[] = 'The money box has TZS '.number_format(max(0, $group->box_money)).' but TZS '.number_format($fund).' will be paid. Bring the money from the bank or phone account to the box first.';
        }

        return ['rows' => $this->divide($rows, $left, max(0.0, $fund)), 'shares' => (float) $rows->sum('shares'), 'debts' => (float) $rows->sum('debts'), 'fund' => $fund,
            'profit' => round($fund - $left, 2), 'paid' => $fund, 'per' => $left > 0 ? $fund / $left * (float) $group->config['share_value'] : 0.0, 'stops' => $stops];
    }

    public function execute(Group $group, bool $takeDebts, int $userId): VicobaShareOut
    {
        return $this->money->change($group, function (Group $group) use ($takeDebts, $userId): VicobaShareOut {
            $plan = $this->preview($group);
            if ($plan['debts'] > 0 && ! $takeDebts) {
                throw new \DomainException('Cannot close the cycle: members still owe TZS '.number_format($plan['debts']).'. Collect it, or agree to take it from their shares.');
            }
            if ($plan['stops'] !== []) {
                throw new \DomainException(implode(' ', $plan['stops']));
            }

            $no = 'SO-'.$group->code.'-'.str_pad((string) $group->cycle_number, 2, '0', STR_PAD_LEFT);
            foreach ($plan['rows']->where('debts', '>', 0) as $row) {
                $this->money->useSharesForDebts($group, $row['member'], $no, $userId);
            }

            $shareOut = VicobaShareOut::create(['institution_id' => $group->institution_id, 'group_id' => $group->id, 'share_out_no' => $no, 'cycle_number' => $group->cycle_number, 'shared_on' => today(),
                'shares' => $plan['shares'], 'used_for_debts' => $plan['debts'], 'profit' => $plan['profit'], 'paid' => $plan['paid'], 'created_by' => $userId]);
            $first = null;
            foreach ($plan['rows'] as $row) {
                $shareOut->lines()->create(['member_id' => $row['member']->id, 'member_name' => $row['member']->name, 'shares' => $row['shares'], 'used_for_debts' => $row['debts'], 'profit' => $row['profit'], 'paid' => $row['paid']]);
                if ($row['paid'] > 0) {
                    $entry = $this->money->entry($group, 'Share_Out', 'out', $row['paid'], $no.' share-out to '.$row['member']->name, $row['member']);
                    $first ??= $entry;
                }
                $row['member']->update(['share_capital' => 0]);
            }

            $group->update(['cycle_status' => 'ShareOut', 'last_share_out_at' => today(), 'loan_fund' => 0]);
            $group->loanRequests()->whereIn('status', ['Waiting', 'Approved'])->update(['status' => 'Cancelled', 'decision_note' => 'The cycle ended']);
            if ($first) {
                $this->journals->post($this->journals->vicobaShareOut($first, $group, round($plan['shares'] - $plan['debts'], 2), $plan['profit'], $userId));
            }
            AuditLog::record('UPDATE', $shareOut, $no, 'Closed VICOBA cycle '.$group->cycle_number.' ('.$group->name.') and shared out TZS '.number_format($plan['paid']));

            return $shareOut;
        });
    }

    /**
     * Whole shillings for everybody; those with the largest part of a shilling left over get the ones that remain.
     *
     * @param  Collection<int, array{member: VicobaMember, shares: float, debts: float, left: float}>  $rows
     * @return Collection<int, array{member: VicobaMember, shares: float, debts: float, left: float, profit: float, paid: float}>
     */
    private function divide(Collection $rows, float $left, float $fund): Collection
    {
        $exact = $rows->map(fn (array $row) => $left > 0 ? $fund * $row['left'] / $left : 0.0);
        $whole = $exact->map(fn (float $amount) => floor(round($amount, 4)));
        $rest = round($fund - $whole->sum(), 2);

        foreach ($exact->map(fn (float $amount, int $at) => $amount - $whole[$at])->sortDesc()->keys() as $at) {
            if ($rest <= 0 || $rows[$at]['left'] <= 0) {
                break;
            }
            $add = min(1.0, $rest);
            $whole[$at] += $add;
            $rest = round($rest - $add, 2);
        }

        return $rows->map(fn (array $row, int $at) => $row + ['paid' => round($whole[$at], 2), 'profit' => round($whole[$at] - $row['left'], 2)]);
    }
}
