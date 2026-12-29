<?php

namespace App\Services;

use App\Models\Group;
use App\Models\VicobaLoan;
use App\Models\VicobaLoanRepayment;
use App\Models\VicobaLoanRequest;
use App\Models\VicobaMeeting;
use App\Models\VicobaMember;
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

    /** @param  array{weeks?: int, purpose?: ?string, guarantors?: ?list<int>, interest?: float}  $terms */
    public function give(Group $group, VicobaMember $member, float $amount, CarbonInterface $date, ?VicobaMeeting $meeting, ?int $userId, array $terms = []): VicobaLoan
    {
        $config = $group->config;
        $weeks = max(1, (int) ($terms['weeks'] ?? $config['cycle_weeks']));
        $interest = $terms['interest'] ?? $this->interest($amount, $weeks, $config);
        $payable = round($amount + $interest, 2);

        return VicobaLoan::create([
            'institution_id' => $group->institution_id, 'group_id' => $group->id, 'meeting_id' => $meeting?->id,
            'member_id' => $member->id, 'client_id' => $member->client_id,
            'loan_no' => 'VL-'.$group->code.'-'.str_pad((string) ($this->lastNumber($group) + 1), 3, '0', STR_PAD_LEFT),
            'principal' => $amount, 'interest_rate' => (float) $config['interest_rate'], 'interest_amount' => $interest,
            'total_payable' => $payable, 'balance' => $payable, 'term_weeks' => $weeks, 'weekly_installment' => round($payable / $weeks, 2),
            'status' => 'Open', 'disbursed_at' => $date, 'due_at' => $date->copy()->addWeeks($weeks), 'created_by' => $userId,
            'purpose' => $terms['purpose'] ?? null, 'guarantors' => ($terms['guarantors'] ?? null) ?: null,
        ]);
    }

    /**
     * Pay loans, the oldest first.
     *
     * @param  Collection<int, VicobaLoan>  $loans
     * @return float The part that is principal; the rest is interest for the group.
     */
    public function repay(Collection $loans, float $amount, CarbonInterface $date, ?VicobaMeeting $meeting, string $note): float
    {
        $remaining = $amount;
        $principal = 0.0;

        foreach ($loans->sortBy('id') as $loan) {
            $apply = min($remaining, (float) $loan->balance);
            if ($apply <= 0) {
                continue;
            }

            $interestLeft = (float) $loan->interest_amount - (float) $loan->interest_paid;
            $after = round((float) $loan->balance - $apply, 2);
            $interest = $after <= 0 ? round($interestLeft, 2) : round($apply * $interestLeft / (float) $loan->balance, 2);

            VicobaLoanRepayment::create([
                'institution_id' => $loan->institution_id, 'group_id' => $loan->group_id, 'meeting_id' => $meeting?->id, 'loan_id' => $loan->id,
                'member_id' => $loan->member_id, 'client_id' => $loan->client_id, 'amount' => $apply, 'interest' => $interest, 'paid_at' => $date, 'note' => $note,
            ]);
            $loan->update(['balance' => $after, 'interest_paid' => (float) $loan->interest_paid + $interest, ...($after <= 0 ? ['status' => 'Closed', 'closed_at' => now()] : [])]);

            $principal += $apply - $interest;
            $remaining = round($remaining - $apply, 2);
        }

        return round($principal, 2);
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
    public function mayGive(Group $group, VicobaMember $member, float $amount, ?VicobaLoanRequest $request): void
    {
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

    private function lastNumber(Group $group): int
    {
        return (int) VicobaLoan::where('group_id', $group->id)->pluck('loan_no')->map(fn (string $no) => (int) substr(strrchr($no, '-') ?: '0', 1))->max();
    }
}
