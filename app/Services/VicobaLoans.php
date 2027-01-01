<?php

namespace App\Services;

use App\Models\Group;
use App\Models\VicobaLoan;
use App\Models\VicobaLoanRepayment;
use App\Models\VicobaLoanRequest;
use App\Models\VicobaMeeting;
use App\Models\VicobaMember;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** What a group lends to its own members: giving, repaying, giving more time and writing off. */
class VicobaLoans
{
    /**
     * Interest is asked once for the whole loan, or for each month of four weeks that it runs.
     *
     * @param  array<string, mixed>  $config
     */
    public function interest(float $amount, int $weeks, array $config): float
    {
        $times = $config['interest_per'] === 'month' ? (int) ceil($weeks / 4) : 1;

        return round($amount * (float) $config['interest_rate'] / 100 * $times, 2);
    }

    /** @param  array{weeks?: int, purpose?: ?string, guarantors?: ?list<int>, interest?: float, rate?: float, fund?: string}  $terms */
    public function give(Group $group, VicobaMember $member, float $amount, CarbonInterface $date, ?VicobaMeeting $meeting, ?int $userId, array $terms = []): VicobaLoan
    {
        $config = $group->config;
        // Without weeks that were agreed to, a loan never runs past the end of the cycle.
        $weeks = max(1, (int) ($terms['weeks'] ?? min((int) $config['cycle_weeks'], $this->weeksLeft($group, $date))));
        $interest = $terms['interest'] ?? $this->interest($amount, $weeks, $config);
        $payable = round($amount + $interest, 2);

        return VicobaLoan::create([
            'institution_id' => $group->institution_id, 'group_id' => $group->id, 'meeting_id' => $meeting?->id,
            'member_id' => $member->id, 'client_id' => $member->client_id,
            'loan_no' => 'VL-'.$group->code.'-'.str_pad((string) ($this->lastNumber($group) + 1), 3, '0', STR_PAD_LEFT),
            'principal' => $amount, 'interest_rate' => $terms['rate'] ?? (float) $config['interest_rate'], 'interest_amount' => $interest,
            'total_payable' => $payable, 'balance' => $payable, 'term_weeks' => $weeks, 'weekly_installment' => round($payable / $weeks, 2),
            'status' => 'Open', 'disbursed_at' => $date, 'due_at' => $date->copy()->addWeeks($weeks), 'created_by' => $userId,
            'fund' => $terms['fund'] ?? 'loan_fund', 'purpose' => $terms['purpose'] ?? null, 'guarantors' => ($terms['guarantors'] ?? null) ?: null,
        ]);
    }

    /**
     * Pay loans, the oldest first.
     *
     * @param  Collection<int, VicobaLoan>  $loans
     * @return array{principal: float, interest: float, social: float, social_interest: float} Of it, `social` went back to the social fund.
     */
    public function repay(Collection $loans, float $amount, CarbonInterface $date, ?VicobaMeeting $meeting, string $note, ?int $ledgerId = null): array
    {
        $remaining = $amount;
        $sum = ['principal' => 0.0, 'interest' => 0.0, 'social' => 0.0, 'social_interest' => 0.0];

        foreach ($loans->sortBy('id') as $loan) {
            $apply = min($remaining, (float) $loan->balance);
            if ($apply <= 0) {
                continue;
            }

            $interestLeft = (float) $loan->interest_amount - (float) $loan->interest_paid;
            $after = round((float) $loan->balance - $apply, 2);
            $interest = $after <= 0 ? round($interestLeft, 2) : round($apply * $interestLeft / (float) $loan->balance, 2);

            VicobaLoanRepayment::create([
                'institution_id' => $loan->institution_id, 'group_id' => $loan->group_id, 'meeting_id' => $meeting?->id, 'loan_id' => $loan->id, 'ledger_id' => $ledgerId,
                'member_id' => $loan->member_id, 'client_id' => $loan->client_id, 'amount' => $apply, 'interest' => $interest, 'paid_at' => $date, 'note' => $note,
            ]);
            $loan->update(['balance' => $after, 'interest_paid' => (float) $loan->interest_paid + $interest, ...($after <= 0 ? ['status' => 'Closed', 'closed_at' => now()] : [])]);

            $sum['principal'] += $apply - $interest;
            $sum['interest'] += $interest;
            if ($loan->fund === 'social_fund') {
                $sum['social'] += $apply;
                $sum['social_interest'] += $interest;
            }
            $remaining = round($remaining - $apply, 2);
        }

        return array_map(fn (float $part) => round($part, 2), $sum);
    }

    /**
     * How much of a payment goes back to the social fund, before it is made: the oldest loans are paid first.
     *
     * @param  Collection<int, VicobaLoan>  $loans
     */
    public function partOfSocial(Collection $loans, float $amount): float
    {
        $social = 0.0;
        foreach ($loans->sortBy('id') as $loan) {
            $apply = min($amount, (float) $loan->balance);
            $social += $loan->fund === 'social_fund' ? $apply : 0;
            $amount = round($amount - $apply, 2);
        }

        return round($social, 2);
    }

    /** Principal still with the member, without the interest not yet paid. */
    public function principalLeft(VicobaLoan $loan): float
    {
        return round((float) $loan->balance - ((float) $loan->interest_amount - (float) $loan->interest_paid), 2);
    }

    /**
     * Whether the member may owe this much now, and what they asked for if the group wants requests first.
     *
     * @throws \DomainException
     */
    public function mayGive(Group $group, VicobaMember $member, float $amount, ?VicobaLoanRequest $request, CarbonInterface $date): void
    {
        $this->endsInCycle($group, $date, $request ? $request->weeks : 1);
        $this->guarantorsStand($group, $request?->guarantors ?? []);
        if (! $group->config['loans_need_request']) {
            return;
        }
        if (! $request) {
            throw new \DomainException("{$member->name}: this group lends only on a loan request that was agreed to. Record the request first.");
        }
        if ($amount > (float) $request->amount) {
            throw new \DomainException("{$member->name}: TZS ".number_format($amount).' is more than the TZS '.number_format((float) $request->amount).' that was agreed to.');
        }
    }

    /** The day by which everything must be paid back, so that it can be shared out. */
    public function cycleEnd(Group $group): CarbonImmutable
    {
        return CarbonImmutable::parse($group->cycle_started_at ?? $group->created_at)->addMonths((int) $group->config['cycle_months']);
    }

    private function weeksLeft(Group $group, CarbonInterface $date): int
    {
        return (int) floor(CarbonImmutable::parse($date)->startOfDay()->diffInDays($this->cycleEnd($group)->startOfDay()) / 7);
    }

    /** @throws \DomainException when a loan given or lengthened on that day would end after the cycle */
    public function endsInCycle(Group $group, CarbonInterface $date, int $weeks): void
    {
        $left = max(0, $this->weeksLeft($group, $date));
        if ($weeks > $left) {
            throw new \DomainException('The cycle of '.$group->name.' ends on '.$this->cycleEnd($group)->format('d M Y').', so every loan must be paid by then: '
                .($left > 0 ? 'at most '.$left.' '.($left === 1 ? 'week' : 'weeks').' from '.$date->format('d M Y').'.' : 'there is no time left. Share out first, or make the cycle longer in the rules.'));
        }
    }

    /**
     * @param  list<int>  $guarantors
     *
     * @throws \DomainException when one of them is no longer there with shares
     */
    public function guarantorsStand(Group $group, array $guarantors): void
    {
        $standing = VicobaMember::whereIn('id', $guarantors)->where('group_id', $group->id)->where('is_active', true)->where('share_capital', '>', 0)->count();
        if ($standing < count(array_unique($guarantors))) {
            throw new \DomainException('Every guarantor must be an active member who holds shares. Record the request again with others.');
        }
    }

    private function lastNumber(Group $group): int
    {
        return (int) VicobaLoan::where('group_id', $group->id)->pluck('loan_no')->map(fn (string $no) => (int) substr(strrchr($no, '-') ?: '0', 1))->max();
    }
}
