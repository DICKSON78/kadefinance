<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Group;
use App\Models\VicobaFundLedger;
use App\Models\VicobaLoan;
use App\Models\VicobaLoanRepayment;
use App\Models\VicobaMeeting;
use App\Models\VicobaMeetingItem;
use App\Models\VicobaMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Records what each member brought and took at a VICOBA meeting, and takes the latest meeting
 * back when it was typed wrongly. Rule breaches are \DomainException.
 */
class VicobaMeetings
{
    public function __construct(private JournalPoster $journals) {}

    /**
     * @param  array<int, array<string, mixed>>  $items  Member (pivot) id => what was typed for them.
     */
    public function record(Group $group, CarbonImmutable $date, array $items, ?string $notes, bool $fineAbsent, int $userId): VicobaMeeting
    {
        return DB::transaction(function () use ($group, $date, $items, $notes, $fineAbsent, $userId): VicobaMeeting {
            // Under a lock, so two people cannot lend out the same money.
            $group = Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            $config = $group->config;

            if ($group->cycle_status !== 'Active') {
                throw new \DomainException('The cycle has been shared out. Start a new cycle before recording a meeting.');
            }
            if ($date->isFuture()) {
                throw new \DomainException('The meeting date cannot be after today.');
            }

            $members = $group->vicobaMembers()->with('client')->where('is_active', true)->get()->keyBy('id');
            $openLoans = VicobaLoan::where('group_id', $group->id)->where('status', 'Open')->orderBy('id')->get()->groupBy('member_id');
            $rows = $this->rows($members, $items, $config, $fineAbsent);
            $this->check($rows, $openLoans, (float) ($config['max_loan_multiple'] ?? 0));

            $sum = fn (string $key): float => round((float) $rows->sum($key), 2);
            $totals = ['shares' => $sum('share_amount'), 'social' => $sum('social'), 'fine' => $sum('fine'), 'repay' => $sum('repay'), 'disb' => $sum('disb')];

            // Shares bought and loans repaid at this meeting can be lent again at once.
            $available = (float) $group->loan_fund + $totals['shares'] + $totals['repay'];
            if ($totals['disb'] > $available) {
                throw new \DomainException('Insufficient loan fund. Available: TZS '.number_format($available).'; requested disbursements: TZS '.number_format($totals['disb']).'.');
            }

            $meeting = VicobaMeeting::create([
                'institution_id' => $group->institution_id, 'group_id' => $group->id,
                'meeting_no' => 'M-'.str_pad((string) ($group->meetings()->withoutGlobalScope('not_reversed')->count() + 1), 3, '0', STR_PAD_LEFT),
                'meeting_date' => $date->toDateString(), 'status' => 'Open',
                'shares_collected' => $totals['shares'], 'social_fund_collected' => $totals['social'], 'fines_collected' => $totals['fine'],
                'loan_repayments_collected' => $totals['repay'], 'loans_disbursed' => $totals['disb'],
                'cash_in' => $totals['shares'] + $totals['social'] + $totals['fine'] + $totals['repay'], 'cash_out' => $totals['disb'],
                'notes' => $notes, 'opened_by' => $userId,
            ]);

            $principalRepaid = 0.0;
            foreach ($rows as $row) {
                $this->item($meeting, $row);
                $principalRepaid += $this->repay($meeting, $row, $openLoans->get($row['member']->id, collect()));
                $this->lend($meeting, $group, $row, $config, $userId);
                $row['member']->update([
                    'share_capital' => $row['member']->share_capital + $row['share_amount'],
                    'social_fund' => $row['member']->social_fund + $row['social'],
                ]);
            }

            $group->increment('loan_fund', $totals['shares'] + $totals['repay'] - $totals['disb']);
            $group->increment('social_fund', $totals['social'] + $totals['fine']);
            $this->journals->post($this->journals->vicobaMeeting($meeting, $group, $totals, $principalRepaid, $userId));

            return $meeting;
        });
    }

    /**
     * Take back the latest meeting: balances, loans and funds return to what they were. What was
     * typed is kept in the audit log and the books get a reversing journal dated today.
     */
    public function reverse(VicobaMeeting $meeting, string $reason, int $userId): void
    {
        DB::transaction(function () use ($meeting, $reason, $userId): void {
            $group = Group::whereKey($meeting->group_id)->lockForUpdate()->firstOrFail();
            $meeting = VicobaMeeting::whereKey($meeting->id)->first() ?? throw new \DomainException('This meeting has already been reversed.');

            if ($group->meetings()->where('id', '>', $meeting->id)->exists()) {
                throw new \DomainException('Only the latest meeting can be reversed. Reverse the later ones first.');
            }
            $lastEntry = (int) $group->fundLedger()->where('meeting_id', $meeting->id)->max('id');
            if ($group->cycle_status !== 'Active' || $group->fundLedger()->whereNull('meeting_id')->where('id', '>', $lastEntry)->exists()) {
                throw new \DomainException('Money left or entered the group fund after this meeting, so it cannot be reversed. Correct it with a fund adjustment.');
            }

            $items = $meeting->items()->get();

            foreach (VicobaLoanRepayment::where('meeting_id', $meeting->id)->get() as $payment) {
                $loan = VicobaLoan::whereKey($payment->loan_id)->firstOrFail();
                $loan->update(['balance' => $loan->balance + $payment->amount, 'status' => 'Open', 'closed_at' => null]);
                $payment->delete();
            }
            // A loan given at the latest meeting has no payments yet.
            VicobaLoan::where('meeting_id', $meeting->id)->delete();

            foreach ($items as $item) {
                VicobaMember::whereKey($item->member_id)->update([
                    'share_capital' => DB::raw('share_capital - '.(float) $item->share_amount),
                    'social_fund' => DB::raw('social_fund - '.(float) $item->social_fund),
                ]);
            }
            $group->decrement('loan_fund', $meeting->shares_collected + $meeting->loan_repayments_collected - $meeting->loans_disbursed);
            $group->decrement('social_fund', $meeting->social_fund_collected + $meeting->fines_collected);

            $group->fundLedger()->where('meeting_id', $meeting->id)->delete();
            $meeting->items()->delete();
            $meeting->update(['status' => 'Reversed', 'notes' => trim($meeting->notes.' Reversed: '.$reason)]);

            if ($journal = $this->journals->existing('vicoba_meeting', $meeting->id)) {
                $this->journals->post($this->journals->reversal($journal, 'vicoba_meeting_reversal', $meeting->id, $reason, $userId));
            }

            AuditLog::create([
                'user_id' => $userId, 'username' => auth()->user()?->username ?? 'system', 'action' => 'REVERSE',
                'entity_type' => 'VicobaMeeting', 'entity_id' => $meeting->id, 'entity_code' => $meeting->meeting_no,
                'summary' => "Reversed VICOBA meeting {$meeting->meeting_no} of {$group->name}: {$reason}",
                'old_values' => $items->map->only(['member_id', 'shares', 'share_amount', 'social_fund', 'fine', 'loan_repayment', 'loan_disbursed'])->all(),
                'institution_id' => $group->institution_id,
            ]);
        });
    }

    /**
     * @param  Collection<int, VicobaMember>  $members
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $config
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(Collection $members, array $items, array $config, bool $fineAbsent): Collection
    {
        return $members->map(function (VicobaMember $member) use ($items, $config, $fineAbsent): ?array {
            $typed = $items[$member->id] ?? [];
            $amount = fn (string $key): float => round((float) ($typed[$key] ?? 0), 2);
            $row = [
                'member' => $member, 'shares' => (int) ($typed['shares'] ?? 0),
                'social' => $amount('social_fund'), 'fine' => $amount('fine'), 'repay' => $amount('loan_repayment'), 'disb' => $amount('loan_disbursed'),
                'notes' => (string) ($typed['notes'] ?? ''),
            ];
            $row['share_amount'] = round($row['shares'] * (float) $config['share_value'], 2);
            $figures = [$row['shares'], $row['social'], $row['fine'], $row['repay'], $row['disb']];

            if (min($figures) < 0) {
                throw new \DomainException('Amounts cannot be negative.');
            }
            if (max($figures) > 0) {
                return $row;
            }

            return $fineAbsent && (float) $config['fine_amount'] > 0
                ? [...$row, 'fine' => (float) $config['fine_amount'], 'notes' => 'Auto-fine (absent)']
                : null;
        })->filter();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  Collection<int, Collection<int, VicobaLoan>>  $openLoans
     */
    private function check(Collection $rows, Collection $openLoans, float $multiple): void
    {
        foreach ($rows as $row) {
            $name = $row['member']->client?->full_name ?? 'Member';
            $owed = round((float) $openLoans->get($row['member']->id, collect())->sum('balance'), 2);

            if ($row['repay'] > $owed) {
                throw new \DomainException("{$name}: the repayment of TZS ".number_format($row['repay']).' is more than the TZS '.number_format($owed).' owed.');
            }

            $limit = ((float) $row['member']->share_capital + $row['share_amount']) * $multiple;
            $total = $owed - $row['repay'] + $row['disb'];
            if ($row['disb'] > 0 && $multiple > 0 && $total > $limit) {
                throw new \DomainException("{$name}: loans of TZS ".number_format($total).' exceed the loan ceiling of '.number_format($multiple, 1).' × shares (TZS '.number_format($limit).')'
                    .($owed > $row['repay'] ? ', counting TZS '.number_format($owed - $row['repay']).' still owed on earlier loans' : '').'.');
            }
        }
    }

    /** @param  array<string, mixed>  $row */
    private function item(VicobaMeeting $meeting, array $row): void
    {
        $who = ['institution_id' => $meeting->institution_id, 'meeting_id' => $meeting->id, 'member_id' => $row['member']->id, 'client_id' => $row['member']->client_id];

        VicobaMeetingItem::create([...$who,
            'shares' => $row['shares'], 'share_amount' => $row['share_amount'], 'social_fund' => $row['social'], 'fine' => $row['fine'],
            'loan_repayment' => $row['repay'], 'loan_disbursed' => $row['disb'], 'notes' => $row['notes'],
        ]);

        foreach ([
            ['Share', 'in', $row['share_amount'], ($row['member']->client?->full_name ?? 'Member').' bought '.$row['shares'].' shares'],
            ['Social_Fund', 'in', $row['social'], 'Weekly social fund contribution'],
            ['Fine', 'in', $row['fine'], 'Meeting fine'],
            ['Loan_Returned', 'in', $row['repay'], 'Loan repayment installment'],
            ['Loan_Given', 'out', $row['disb'], 'Internal loan disbursed'],
        ] as [$type, $direction, $amount, $note]) {
            if ($amount > 0) {
                VicobaFundLedger::create([...$who, 'group_id' => $meeting->group_id, 'type' => $type, 'direction' => $direction, 'amount' => $amount, 'note' => $note]);
            }
        }
    }

    /**
     * Pay the member's open loans, oldest first.
     *
     * @param  array<string, mixed>  $row
     * @param  Collection<int, VicobaLoan>  $loans
     * @return float The part that is principal; the rest is interest for the group.
     */
    private function repay(VicobaMeeting $meeting, array $row, Collection $loans): float
    {
        $remaining = $row['repay'];
        $principal = 0.0;

        foreach ($loans as $loan) {
            $apply = min($remaining, (float) $loan->balance);
            if ($apply <= 0) {
                continue;
            }

            VicobaLoanRepayment::create([
                'institution_id' => $meeting->institution_id, 'group_id' => $meeting->group_id, 'meeting_id' => $meeting->id, 'loan_id' => $loan->id,
                'member_id' => $row['member']->id, 'client_id' => $row['member']->client_id, 'amount' => $apply,
                'paid_at' => $meeting->meeting_date, 'note' => 'Meeting '.$meeting->meeting_no,
            ]);

            // The part of what is paid so far that is interest, now and before.
            $interestIn = fn (float $balance): float => round(($loan->total_payable - $balance) * $loan->interest_amount / $loan->total_payable, 2);
            $after = round((float) $loan->balance - $apply, 2);
            $principal += $apply - ($interestIn($after) - $interestIn((float) $loan->balance));

            $loan->update(['balance' => $after, ...($after <= 0 ? ['status' => 'Closed', 'closed_at' => now()] : [])]);
            $remaining = round($remaining - $apply, 2);
        }

        return $principal;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $config
     */
    private function lend(VicobaMeeting $meeting, Group $group, array $row, array $config, int $userId): void
    {
        if ($row['disb'] <= 0) {
            return;
        }

        $rate = (float) ($config['interest_rate'] ?? 0);
        $interest = round($row['disb'] * $rate / 100, 2);
        $payable = round($row['disb'] + $interest, 2);
        $weeks = max(1, (int) ($config['cycle_weeks'] ?? 52));

        VicobaLoan::create([
            'institution_id' => $group->institution_id, 'group_id' => $group->id, 'meeting_id' => $meeting->id,
            'member_id' => $row['member']->id, 'client_id' => $row['member']->client_id,
            'loan_no' => 'VL-'.$group->code.'-'.str_pad((string) ($this->lastLoanNumber($group) + 1), 3, '0', STR_PAD_LEFT),
            'principal' => $row['disb'], 'interest_rate' => $rate, 'interest_amount' => $interest,
            'total_payable' => $payable, 'balance' => $payable, 'term_weeks' => $weeks, 'weekly_installment' => round($payable / $weeks, 2),
            'status' => 'Open', 'disbursed_at' => $meeting->meeting_date, 'due_at' => $meeting->meeting_date->copy()->addWeeks($weeks), 'created_by' => $userId,
        ]);
    }

    private function lastLoanNumber(Group $group): int
    {
        return (int) VicobaLoan::where('group_id', $group->id)->pluck('loan_no')->map(fn (string $no) => (int) substr(strrchr($no, '-'), 1))->max();
    }
}
