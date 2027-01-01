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
 * paid for it and its part of the profit (or loss). Shares used to clear a debt earn nothing, and after a loss
 * they pay only what they are worth. The social fund stays, or is divided equally when the group wants it so.
 */
class VicobaShareOuts
{
    public function __construct(private VicobaMoney $money, private JournalPoster $journals) {}

    /**
     * What each member would get now, if debts are taken from their shares.
     *
     * @return array{rows: Collection<int, array{member: VicobaMember, shares: float, debts: float, used: float, left: float, profit: float, paid: float, social: float}>, shares: float, debts: float, used: float, fund: float, profit: float, paid: float, per: float, price: float, social: float, social_each: float, stops: list<string>}
     */
    public function preview(Group $group, bool $shareSocial = false): array
    {
        $members = $group->vicobaMembers()->with('client')->orderBy('id')->get();
        $loans = VicobaLoan::where('group_id', $group->id)->where('status', 'Open')->get()->groupBy('member_id');
        $fines = VicobaFine::where('group_id', $group->id)->where('status', 'Open')->get()->groupBy('member_id');
        $finesMove = $group->config['fines_to'] === 'social_fund';
        $stops = [];
        $moved = 0.0;

        $rows = $members->map(function (VicobaMember $member) use ($loans, $fines, $finesMove, &$moved): array {
            $fine = $fines->get($member->id, collect())->sum(fn (VicobaFine $one) => $one->owed());
            $own = $loans->get($member->id, collect());
            // What is owed to the social fund leaves the loan fund when it is paid with shares.
            $moved += ($finesMove ? $fine : 0) + (float) $own->where('fund', 'social_fund')->sum('balance');

            return ['member' => $member, 'shares' => (float) $member->share_capital, 'debts' => round((float) $own->sum('balance') + $fine, 2)];
        })->values();

        $moved = round($moved, 2);
        $fund = round((float) $group->loan_fund - $moved, 2);
        [$shares, $debts] = [(float) $rows->sum('shares'), (float) $rows->sum('debts')];
        $price = $shares > 0 ? max(0.0, min(1.0, ($fund + $debts) / $shares)) : 1.0;

        $social = round((float) $group->social_fund + $moved, 2);
        $active = $rows->filter(fn (array $row) => (bool) $row['member']->is_active)->count();
        $each = $shareSocial && $active > 0 ? floor($social / $active) : 0.0;
        $rows = $rows->map(function (array $row) use ($price, $each, &$stops): array {
            $used = $row['debts'] > 0 ? ($price > 0 ? round($row['debts'] / $price, 2) : INF) : 0.0;
            if ($used > $row['shares']) {
                $stops[] = $row['member']->name.' owes TZS '.number_format($row['debts']).', more than their shares of TZS '.number_format($row['shares']).($price < 1 ? ', worth TZS '.number_format($row['shares'] * $price).' after the loss' : '').'. Collect the difference or write the loan off.';
                $used = $row['shares'];
            }

            return $row + ['used' => $used, 'left' => max(0.0, round($row['shares'] - $used, 2)), 'social' => $row['member']->is_active ? $each : 0.0];
        })->filter(fn (array $row) => $row['shares'] > 0 || $row['debts'] > 0 || $row['social'] > 0)->values();

        $left = round((float) $rows->sum('left'), 2);
        $paidSocial = round((float) $rows->sum('social'), 2);
        if ((float) $group->borrowed > 0) {
            $stops[] = 'The group still owes its lenders TZS '.number_format((float) $group->borrowed).'. Pay them back first.';
        }
        if ($fund > 0 && $left <= 0) {
            $stops[] = 'No member holds shares, so there is nobody to share the fund with.';
        }
        if ($loans->isEmpty() && $group->outstanding_internal_loans > 0) {
            $stops[] = 'Internal loans of TZS '.number_format($group->outstanding_internal_loans).' are still outstanding. Collect repayments first.';
        }
        if ($fund + $paidSocial > $group->box_money) {
            $stops[] = 'The money box has TZS '.number_format(max(0, $group->box_money)).' but TZS '.number_format($fund + $paidSocial).' will be paid. Bring the money from the bank or phone account to the box first.';
        }

        return ['rows' => $this->divide($rows, $left, max(0.0, $fund)), 'shares' => $shares, 'debts' => $debts, 'used' => round((float) $rows->sum('used'), 2), 'fund' => $fund,
            'profit' => round($fund - $left, 2), 'paid' => $fund, 'per' => $left > 0 ? $fund / $left * (float) $group->config['share_value'] : 0.0, 'price' => $price, 'social' => $paidSocial, 'social_each' => $each, 'stops' => $stops];
    }

    public function execute(Group $group, bool $takeDebts, int $userId, bool $shareSocial = false, bool $isEarly = false): VicobaShareOut
    {
        return $this->money->change($group, function (Group $group) use ($takeDebts, $userId, $shareSocial, $isEarly): VicobaShareOut {
            $end = app(VicobaLoans::class)->cycleEnd($group);
            if (! $isEarly && today()->lt($end->subMonth())) {
                throw new \DomainException('This cycle ends on '.$end->format('d M Y').', more than a month from now. Tick that the group agreed to share out early.');
            }
            $plan = $this->preview($group, $shareSocial);
            if ($plan['debts'] > 0 && ! $takeDebts) {
                throw new \DomainException('Cannot close the cycle: members still owe TZS '.number_format($plan['debts']).'. Collect it, or agree to take it from their shares.');
            }
            if ($plan['stops'] !== []) {
                throw new \DomainException(implode(' ', $plan['stops']));
            }

            $no = 'SO-'.$group->code.'-'.str_pad((string) $group->cycle_number, 2, '0', STR_PAD_LEFT);
            foreach ($plan['rows']->where('debts', '>', 0) as $row) {
                $this->money->useSharesForDebts($group, $row['member'], $no, $userId, $plan['price']);
            }

            $shareOut = VicobaShareOut::create(['institution_id' => $group->institution_id, 'group_id' => $group->id, 'share_out_no' => $no, 'cycle_number' => $group->cycle_number, 'shared_on' => today(),
                'shares' => $plan['shares'], 'used_for_debts' => $plan['used'], 'profit' => $plan['profit'], 'paid' => $plan['paid'], 'social_paid' => $plan['social'], 'created_by' => $userId]);
            $first = $firstSocial = null;
            foreach ($plan['rows'] as $row) {
                $shareOut->lines()->create(['member_id' => $row['member']->id, 'member_name' => $row['member']->name, 'shares' => $row['shares'], 'used_for_debts' => $row['used'], 'profit' => $row['profit'], 'paid' => $row['paid'], 'social' => $row['social']]);
                if ($row['paid'] > 0) {
                    $entry = $this->money->entry($group, 'Share_Out', 'out', $row['paid'], $no.' share-out to '.$row['member']->name, $row['member']);
                    $first ??= $entry;
                }
                if ($row['social'] > 0) {
                    $entry = $this->money->entry($group, 'Social_Share', 'out', $row['social'], $no.' social fund to '.$row['member']->name, $row['member'], ['fund' => 'social_fund']);
                    $firstSocial ??= $entry;
                }
                $row['member']->update(['share_capital' => 0, ...($shareSocial ? ['social_fund' => 0] : [])]);
            }

            $group->decrement('social_fund', $plan['social']);
            $group->update(['cycle_status' => 'ShareOut', 'last_share_out_at' => today(), 'loan_fund' => 0]);
            $group->loanRequests()->whereIn('status', ['Waiting', 'Approved'])->update(['status' => 'Cancelled', 'decision_note' => 'The cycle ended']);
            $shares = round($plan['shares'] - $plan['used'], 2);
            $box = JournalPoster::VICOBA_PLACES['box'];
            if ($first || $shares > 0) {
                $this->journals->post($this->journals->vicobaMoney('vicoba_shareout', $first->id ?? $shareOut->id, $group, today()->toDateString(), 'VICOBA share-out, cycle '.$group->cycle_number,
                    // After a loss the members get back less than they saved.
                    [JournalPoster::VICOBA_SHARES => $shares, JournalPoster::VICOBA_SURPLUS => $plan['profit'], $box => -$plan['paid']], $userId));
            }
            if ($firstSocial) {
                $this->journals->post($this->journals->vicobaMoney('vicoba_social_share', $firstSocial->id, $group, today()->toDateString(), 'VICOBA social fund shared, cycle '.$group->cycle_number,
                    [JournalPoster::VICOBA_SOCIAL_FUND => $plan['social'], $box => -$plan['social']], $userId));
            }
            AuditLog::record('UPDATE', $shareOut, $no, 'Closed VICOBA cycle '.$group->cycle_number.' ('.$group->name.') and shared out TZS '.number_format($plan['paid'] + $plan['social']).($isEarly && today()->lt($end->subMonth()) ? ', before its time' : ''));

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
