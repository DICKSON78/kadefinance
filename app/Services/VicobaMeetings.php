<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Group;
use App\Models\VicobaAttendance;
use App\Models\VicobaFundLedger;
use App\Models\VicobaLoan;
use App\Models\VicobaLoanRepayment;
use App\Models\VicobaLoanRequest;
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
    public function __construct(private JournalPoster $journals, private VicobaLoans $loans, private VicobaFines $fines) {}

    /**
     * @param  array<int, array<string, mixed>>  $items  Member (pivot) id => what was typed for them.
     * @param  bool  $fineAbsent  Give the fines of the group's rules to those who were absent or late.
     * @param  array{place?: ?string, agenda?: ?string, minutes?: ?string, cash_counted?: ?float, device_key?: ?string}  $about
     */
    public function record(Group $group, CarbonImmutable $date, array $items, ?string $notes, bool $fineAbsent, int $userId, array $about = []): VicobaMeeting
    {
        return DB::transaction(function () use ($group, $date, $items, $notes, $fineAbsent, $userId, $about): VicobaMeeting {
            // Under a lock, so two people cannot lend out the same money.
            $group = Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            $config = $group->config;

            if ($group->cycle_status !== 'Active') {
                throw new \DomainException('The cycle has been shared out. Start a new cycle before recording a meeting.');
            }
            if ($date->isFuture()) {
                throw new \DomainException('The meeting date cannot be after today.');
            }
            $this->mayMeet($group, $date);

            $members = $group->vicobaMembers()->with('client')->where('is_active', true)->get()->keyBy('id');
            $openLoans = VicobaLoan::where('group_id', $group->id)->where('status', 'Open')->orderBy('id')->get()->groupBy('member_id');
            $requests = VicobaLoanRequest::where('group_id', $group->id)->where('status', 'Approved')->orderBy('id')->get()->groupBy('member_id');
            $rows = $this->rows($members, $items, $config);
            $this->check($group, $rows, $openLoans, $requests, $items, $date);

            $sum = fn (string $key): float => round((float) $rows->sum($key), 2);
            $totals = ['shares' => $sum('share_amount'), 'social' => $sum('social'), 'fine' => $sum('fine'), 'repay' => $sum('repay'), 'disb' => $sum('disb')];
            $toSocial = round($rows->sum(fn (array $row) => $this->loans->partOfSocial($openLoans->get($row['member']->id, collect()), $row['repay'])), 2);

            // Shares bought and loans repaid at this meeting can be lent again at once.
            $finesToLoans = $config['fines_to'] === 'loan_fund' ? $totals['fine'] : 0.0;
            $available = (float) $group->loan_fund + $totals['shares'] + $totals['repay'] - $toSocial + $finesToLoans;
            if ($totals['disb'] > $available) {
                throw new \DomainException('Insufficient loan fund. Available: TZS '.number_format($available).'; requested disbursements: TZS '.number_format($totals['disb']).'.');
            }

            $cashIn = round($totals['shares'] + $totals['social'] + $totals['fine'] + $totals['repay'], 2);
            $box = round($group->box_money + $cashIn - $totals['disb'], 2);
            if ($totals['disb'] > 0 && $box < 0) {
                throw new \DomainException('The money box is short by TZS '.number_format(-$box).'. Move money from the bank or phone account to the box first.');
            }

            $meeting = VicobaMeeting::create([
                'institution_id' => $group->institution_id, 'group_id' => $group->id,
                'meeting_no' => 'M-'.str_pad((string) ($group->meetings()->withoutGlobalScope('not_reversed')->count() + 1), 3, '0', STR_PAD_LEFT),
                'meeting_date' => $date->toDateString(), 'status' => 'Open',
                'shares_collected' => $totals['shares'], 'social_fund_collected' => $totals['social'], 'fines_collected' => $totals['fine'],
                'loan_repayments_collected' => $totals['repay'], 'loans_disbursed' => $totals['disb'],
                'cash_in' => $cashIn, 'cash_out' => $totals['disb'],
                'notes' => $notes, 'opened_by' => $userId, 'cycle_number' => $group->cycle_number, 'fines_to' => $config['fines_to'],
                'place' => $about['place'] ?? $config['meeting_place'], 'agenda' => $about['agenda'] ?? null, 'minutes' => $about['minutes'] ?? null,
                'cash_expected' => $box, 'cash_counted' => $about['cash_counted'] ?? null, 'repaid_to_social' => $toSocial, 'device_key' => $about['device_key'] ?? null,
            ]);

            $repaid = ['principal' => 0.0, 'interest' => 0.0, 'social' => 0.0, 'social_interest' => 0.0];
            $this->attendance($meeting, $members, $items, $rows, $config, $fineAbsent, $userId);
            foreach ($rows as $row) {
                $own = $openLoans->get($row['member']->id, collect());
                $this->item($meeting, $row, $this->loans->partOfSocial($own, $row['repay']));
                $this->fines->pay($row['member'], $row['fine'], $meeting->meeting_date, $meeting, $userId);
                $paid = $this->loans->repay($own, $row['repay'], $meeting->meeting_date, $meeting, 'Meeting '.$meeting->meeting_no);
                $repaid = array_map(fn (string $part) => round($repaid[$part] + $paid[$part], 2), array_combine(array_keys($repaid), array_keys($repaid)));
                $this->lend($meeting, $group, $row, $requests->get($row['member']->id)?->first(), $userId);
                $row['member']->update([
                    'share_capital' => $row['member']->share_capital + $row['share_amount'],
                    'social_fund' => $row['member']->social_fund + $row['social'],
                ]);
            }

            $group->increment('loan_fund', $totals['shares'] + $totals['repay'] - $toSocial + $finesToLoans - $totals['disb']);
            $group->increment('social_fund', $totals['social'] + $toSocial + $totals['fine'] - $finesToLoans);
            $this->journals->post($this->journals->vicobaMeeting($meeting, $group, $totals, $repaid, $userId));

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
            if ($group->cycle_status !== 'Active' || (int) $group->changed_after_meeting_id >= $meeting->id
                || ($lastEntry > 0 && $group->fundLedger()->whereNull('meeting_id')->where('id', '>', $lastEntry)->exists())) {
                throw new \DomainException('Money, shares or loans of the group changed after this meeting, so it cannot be reversed. Take back what was wrong by itself, or record what is missing at the next meeting.');
            }
            if ($group->box_money - $meeting->cash_in + $meeting->cash_out < 0) {
                throw new \DomainException('Money of this meeting was already taken to the bank or phone account. Bring it back to the box first.');
            }

            $items = $meeting->items()->get();

            foreach (VicobaLoanRepayment::where('meeting_id', $meeting->id)->get() as $payment) {
                $loan = VicobaLoan::whereKey($payment->loan_id)->firstOrFail();
                $loan->update(['balance' => $loan->balance + $payment->amount, 'interest_paid' => $loan->interest_paid - $payment->interest, 'status' => 'Open', 'closed_at' => null]);
                $payment->delete();
            }
            // A loan given at the latest meeting has no payments yet. What was asked for waits again.
            VicobaLoanRequest::whereIn('loan_id', VicobaLoan::where('meeting_id', $meeting->id)->select('id'))->update(['status' => 'Approved', 'loan_id' => null]);
            VicobaLoan::where('meeting_id', $meeting->id)->delete();

            foreach ($items as $item) {
                VicobaMember::whereKey($item->member_id)->update([
                    'share_capital' => DB::raw('share_capital - '.(float) $item->share_amount),
                    'social_fund' => DB::raw('social_fund - '.(float) $item->social_fund),
                ]);
            }
            $this->fines->undo($meeting);
            $meeting->attendance()->delete();
            $finesToLoans = $meeting->fines_to === 'loan_fund' ? (float) $meeting->fines_collected : 0.0;
            $group->decrement('loan_fund', $meeting->shares_collected + $meeting->loan_repayments_collected - $meeting->repaid_to_social + $finesToLoans - $meeting->loans_disbursed);
            $group->decrement('social_fund', $meeting->social_fund_collected + $meeting->repaid_to_social + $meeting->fines_collected - $finesToLoans);

            $group->fundLedger()->where('meeting_id', $meeting->id)->delete();
            $meeting->items()->delete();
            $meeting->update(['status' => 'Reversed', 'notes' => trim($meeting->notes.' Reversed: '.$reason), 'device_key' => null]);

            if ($journal = $this->journals->existing('vicoba_meeting', $meeting->id)) {
                $this->journals->post($this->journals->vicobaUndo($journal, 'vicoba_meeting_reversal', $meeting->id, $reason, $userId));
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

    /** Meetings follow each other, one a day, from the day the cycle began. Otherwise a meeting typed twice doubles everything. */
    private function mayMeet(Group $group, CarbonImmutable $date): void
    {
        if ($group->cycle_started_at && $date->lt($group->cycle_started_at)) {
            throw new \DomainException('This cycle began on '.$group->cycle_started_at->format('d M Y').', so a meeting cannot be before that. If it began earlier, correct the day under the settings of the group.');
        }
        $last = $group->meetings()->orderByDesc('meeting_date')->orderByDesc('id')->first();
        if ($last && $date->isSameDay($last->meeting_date)) {
            throw new \DomainException('The meeting of '.$date->format('d M Y').' is already recorded ('.$last->meeting_no.'). Take it back if it was wrong, or write the right day.');
        }
        if ($last && $date->lt($last->meeting_date)) {
            throw new \DomainException('A later meeting, of '.$last->meeting_date->format('d M Y').', is already recorded. Meetings are recorded one after the other.');
        }
    }

    /**
     * @param  Collection<int, VicobaMember>  $members
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $config
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(Collection $members, array $items, array $config): Collection
    {
        // Money typed for somebody who left since the form was opened must not vanish without a word.
        foreach (array_diff_key($items, $members->all()) as $id => $typed) {
            if (array_filter(array_intersect_key($typed, array_flip(['shares', 'social_fund', 'fine', 'loan_repayment', 'loan_disbursed'])), fn (mixed $amount) => (float) $amount != 0.0)) {
                throw new \DomainException((VicobaMember::with('client')->find($id)?->name ?? 'Somebody in the form').' is no longer an active member of this group, but money was typed for them. Open the form again, or take them back into the group first.');
            }
        }

        return $members->map(function (VicobaMember $member) use ($items, $config): ?array {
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
            if ($row['shares'] > 0 && $config['max_shares'] > 0 && $row['shares'] > $config['max_shares']) {
                throw new \DomainException("{$member->name}: a member may buy at most ".$config['max_shares'].' shares at one meeting.');
            }
            if ($row['shares'] > 0 && $row['shares'] < $config['min_shares']) {
                throw new \DomainException("{$member->name}: a member buys at least ".$config['min_shares'].' shares at a meeting.');
            }

            return max($figures) > 0 ? $row : null;
        })->filter();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  Collection<int, Collection<int, VicobaLoan>>  $openLoans
     * @param  Collection<int, Collection<int, VicobaLoanRequest>>  $requests
     * @param  array<int, array<string, mixed>>  $items
     */
    private function check(Group $group, Collection $rows, Collection $openLoans, Collection $requests, array $items, CarbonImmutable $date): void
    {
        $multiple = (float) $group->config['max_loan_multiple'];
        foreach ($rows as $row) {
            $name = $row['member']->client?->full_name ?? 'Member';
            $owed = round((float) $openLoans->get($row['member']->id, collect())->sum('balance'), 2);

            if ($row['repay'] > $owed) {
                throw new \DomainException("{$name}: the repayment of TZS ".number_format($row['repay']).' is more than the TZS '.number_format($owed).' owed.');
            }

            if ($row['disb'] > 0) {
                if (in_array($items[$row['member']->id]['attendance'] ?? null, ['Absent', 'Excused'], true)) {
                    throw new \DomainException("{$name} was not at the meeting, so no loan can be given to them there.");
                }
                $late = round($openLoans->get($row['member']->id, collect())->sum(fn (VicobaLoan $loan) => $loan->lateBy($date)) - $row['repay'], 2);
                if ($late > 0) {
                    throw new \DomainException("{$name} is late with TZS ".number_format($late).' of an earlier loan. That is paid before a new loan is given.');
                }
                $this->loans->mayGive($group, $row['member'], $row['disb'], $requests->get($row['member']->id)?->first(), $date);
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
    private function item(VicobaMeeting $meeting, array $row, float $toSocial): void
    {
        $who = ['institution_id' => $meeting->institution_id, 'meeting_id' => $meeting->id, 'member_id' => $row['member']->id, 'client_id' => $row['member']->client_id];

        VicobaMeetingItem::create([...$who,
            'shares' => $row['shares'], 'share_amount' => $row['share_amount'], 'social_fund' => $row['social'], 'fine' => $row['fine'],
            'loan_repayment' => $row['repay'], 'loan_disbursed' => $row['disb'], 'notes' => $row['notes'],
        ]);

        foreach ([
            ['Share', 'in', $row['share_amount'], ($row['member']->client?->full_name ?? 'Member').' bought '.$row['shares'].' shares'],
            ['Social_Fund', 'in', $row['social'], 'Weekly social fund contribution'],
            ['Fine', 'in', $row['fine'], 'Fine paid'],
            ['Loan_Returned', 'in', round($row['repay'] - $toSocial, 2), 'Loan repayment installment'],
            ['Loan_Returned', 'in', $toSocial, 'Emergency loan repaid', 'social_fund'],
            ['Loan_Given', 'out', $row['disb'], 'Internal loan disbursed'],
        ] as $line) {
            [$type, $direction, $amount, $note] = $line;
            if ($amount > 0) {
                VicobaFundLedger::create([...$who, 'group_id' => $meeting->group_id, 'type' => $type, 'direction' => $direction, 'amount' => $amount, 'note' => $note,
                    'fund' => $line[4] ?? match ($type) {
                        'Social_Fund' => 'social_fund', 'Fine' => $meeting->fines_to, default => 'loan_fund'
                    }, 'happened_on' => $meeting->meeting_date, 'cycle_number' => $meeting->cycle_number]);
            }
        }
    }

    /**
     * Who came. A member with money at the meeting was there, unless something else was marked.
     *
     * @param  Collection<int, VicobaMember>  $members
     * @param  array<int, array<string, mixed>>  $items
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $config
     */
    private function attendance(VicobaMeeting $meeting, Collection $members, array $items, Collection $rows, array $config, bool $giveFines, int $userId): void
    {
        foreach ($members as $member) {
            $status = $items[$member->id]['attendance'] ?? null;
            $status = in_array($status, VicobaAttendance::STATUSES, true) ? $status : ($rows->has($member->id) ? 'Present' : ($giveFines ? 'Absent' : null));
            if (! $status) {
                continue;
            }

            VicobaAttendance::create(['institution_id' => $meeting->institution_id, 'group_id' => $meeting->group_id, 'meeting_id' => $meeting->id, 'member_id' => $member->id, 'status' => $status]);

            $fine = (float) match ($status) {
                'Absent' => $config['fine_amount'], 'Late' => $config['late_fine'], default => 0
            };
            if ($giveFines && $fine > 0) {
                $this->fines->give($member, $status === 'Absent' ? 'Absent from the meeting' : 'Late for the meeting', $fine, $meeting->meeting_date, $meeting, $userId);
            }
        }
    }

    /** @param  array<string, mixed>  $row */
    private function lend(VicobaMeeting $meeting, Group $group, array $row, ?VicobaLoanRequest $request, int $userId): void
    {
        if ($row['disb'] <= 0) {
            return;
        }

        $loan = $this->loans->give($group, $row['member'], $row['disb'], $meeting->meeting_date, $meeting, $userId, $request ? ['weeks' => $request->weeks, 'purpose' => $request->purpose, 'guarantors' => $request->guarantors] : []);
        $request?->update(['status' => 'Given', 'loan_id' => $loan->id]);
    }
}
