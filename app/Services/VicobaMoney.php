<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Group;
use App\Models\VicobaFine;
use App\Models\VicobaFundLedger;
use App\Models\VicobaLoan;
use App\Models\VicobaMember;
use App\Models\VicobaShareMove;
use App\Models\VicobaTransfer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Everything that moves a group's money, shares or loans outside a meeting. Each change locks the group,
 * writes its fund ledger and the books together. Rule breaches are \DomainException.
 */
class VicobaMoney
{
    /** Money that came from a lender is owed, never shared out. */
    public const BORROWING = ['Loan from a lender', 'Lender paid back'];

    /** Debts cleared with shares are in the ledger, but no cash moved. */
    public const NO_CASH = 'Cleared with shares';

    public const MONEY_IN = ['Income of the group’s business', 'Grant or gift', 'Membership fee', 'Bank interest', 'Loan from a lender', 'Other money in'];

    public const MONEY_OUT = ['Books and stationery', 'Transport', 'Bank or phone charges', 'Money put in the group’s business', 'Training', 'Lender paid back', 'Other money out'];

    public const HELP = ['Sickness', 'Death in the family', 'Birth', 'Wedding', 'Fire or accident', 'School fees', 'Other need'];

    public function __construct(private JournalPoster $journals, private VicobaLoans $loans, private VicobaFines $fines) {}

    /**
     * @template T
     *
     * @param  callable(Group): T  $do
     * @return T
     */
    public function change(Group $group, callable $do, bool $openCycle = true): mixed
    {
        return DB::transaction(function () use ($group, $do, $openCycle) {
            $group = Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            if ($openCycle && $group->cycle_status !== 'Active') {
                throw new \DomainException('The cycle has been shared out. Start a new cycle first.');
            }
            $result = $do($group);
            // The latest meeting can no longer be taken back: what came after it counted on its figures.
            $group->update(['changed_after_meeting_id' => $group->meetings()->max('id')]);

            return $result;
        });
    }

    /** @param  array<string, mixed>  $more */
    public function entry(Group $group, string $type, string $direction, float $amount, string $note, ?VicobaMember $member = null, array $more = []): VicobaFundLedger
    {
        return VicobaFundLedger::create([
            'institution_id' => $group->institution_id, 'group_id' => $group->id, 'member_id' => $member?->id, 'client_id' => $member?->client_id,
            'type' => $type, 'direction' => $direction, 'amount' => $amount, 'note' => $note, 'cycle_number' => $group->cycle_number, ...$more,
        ]);
    }

    public function needBox(Group $group, float $amount): void
    {
        if ($amount > $group->box_money) {
            throw new \DomainException('The money box has only TZS '.number_format(max(0, $group->box_money)).'. Move money from the bank or phone account to the box first.');
        }
    }

    /** Help from the social fund. It is the group that decides, so it may be more than the member ever put in. */
    public function help(Group $group, VicobaMember $member, float $amount, string $reason, ?string $note, CarbonImmutable $date, int $userId): void
    {
        $this->change($group, function (Group $group) use ($member, $amount, $reason, $note, $date, $userId): void {
            if ($amount > (float) $group->social_fund) {
                throw new \DomainException('Group social fund balance is only TZS '.number_format((float) $group->social_fund).'.');
            }
            $this->needBox($group, $amount);

            $entry = $this->entry($group, 'Social_Fund_Out', 'out', $amount, $note ?: $reason, $member, ['fund' => 'social_fund', 'category' => $reason, 'happened_on' => $date]);
            $group->decrement('social_fund', $amount);
            $member->update(['social_fund' => max(0, (float) $member->social_fund - $amount)]);
            $this->journals->post($this->journals->vicobaSocialPayout($entry, $group, $userId));
            AuditLog::record('UPDATE', $entry, $group->code, 'Social fund of '.$group->name.': TZS '.number_format($amount).' to '.$member->name.' ('.$reason.')');
        }, false);
    }

    /** Money that is not from a member at a meeting: income, gifts, costs, and loans the group itself takes. */
    public function other(Group $group, string $fund, string $direction, float $amount, ?string $category, string $note, CarbonImmutable $date, int $userId): void
    {
        $this->change($group, function (Group $group) use ($fund, $direction, $amount, $category, $note, $date, $userId): void {
            $borrowing = in_array($category, self::BORROWING, true);
            if ($borrowing && $fund !== 'loan_fund') {
                throw new \DomainException('Money borrowed from a lender goes to the loan fund.');
            }
            if ($direction === 'out') {
                if ($amount > (float) $group->{$fund}) {
                    throw new \DomainException(($fund === 'loan_fund' ? 'Loan Fund' : 'Social Fund').' balance is only TZS '.number_format((float) $group->{$fund}).'.');
                }
                if ($borrowing && $amount > (float) $group->borrowed) {
                    throw new \DomainException('The group owes its lenders only TZS '.number_format((float) $group->borrowed).'. Record interest and charges as another cost.');
                }
                $this->needBox($group, $amount);
            }

            $entry = $this->entry($group, 'Adjustment', $direction, $amount, $note, null, ['fund' => $fund, 'category' => $category, 'happened_on' => $date]);
            $signed = $direction === 'in' ? $amount : -$amount;
            $group->increment($fund, $signed);
            if ($borrowing) {
                $group->increment('borrowed', $signed);
            }
            $this->journals->post($this->journals->vicobaAdjustment($entry, $group, $fund, $userId));
            AuditLog::record('UPDATE', $entry, $group->code, $group->name.': TZS '.number_format($amount).' '.$direction.', '.($category ? $category.', ' : '').$note);
        }, false);
    }

    /** The bank and phone accounts are where the money is kept; the funds themselves do not change. */
    public function move(Group $group, string $from, string $to, float $amount, CarbonImmutable $date, ?string $reference, ?string $note, int $userId): void
    {
        DB::transaction(function () use ($group, $from, $to, $amount, $date, $reference, $note, $userId): void {
            $group = Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            $held = ['box' => $group->box_money, 'bank' => (float) $group->bank_money, 'mobile' => (float) $group->mobile_money];
            if ($from === $to) {
                throw new \DomainException('Choose two different places.');
            }
            if ($amount > $held[$from]) {
                throw new \DomainException(VicobaTransfer::PLACES[$from].' has only TZS '.number_format(max(0, $held[$from])).'.');
            }

            $transfer = VicobaTransfer::create(['institution_id' => $group->institution_id, 'group_id' => $group->id, 'from_place' => $from, 'to_place' => $to,
                'amount' => $amount, 'moved_on' => $date, 'reference' => $reference, 'note' => $note, 'created_by' => $userId]);
            foreach ([[$from, -$amount], [$to, $amount]] as [$place, $change]) {
                if ($place !== 'box') {
                    $group->increment($place.'_money', $change);
                }
            }
            $accounts = ['box' => JournalPoster::CASH, 'bank' => JournalPoster::BANK, 'mobile' => JournalPoster::MOBILE_MONEY];
            $this->journals->post($this->journals->vicobaMoney('vicoba_transfer', $transfer->id, $group, $date->toDateString(), 'VICOBA money moved, '.VicobaTransfer::PLACES[$from].' to '.VicobaTransfer::PLACES[$to],
                [$accounts[$to] => $amount, $accounts[$from] => -$amount], $userId));
            AuditLog::record('UPDATE', $transfer, $group->code, $group->name.': TZS '.number_format($amount).' moved, '.VicobaTransfer::PLACES[$from].' to '.VicobaTransfer::PLACES[$to]);
        });
    }

    /** A member takes shares back during the cycle: at the price paid for them, without a profit. */
    public function withdrawShares(Group $group, VicobaMember $member, float $amount, string $reason, int $userId): void
    {
        $this->change($group, function (Group $group) use ($member, $amount, $reason, $userId): void {
            $member = $this->fresh($member);
            $this->sharesFree($group, $member, $amount);
            $this->payShares($group, $member, $amount, $reason, $userId);
        });
    }

    /** Shares given to another member. No money moves. */
    public function giveShares(Group $group, VicobaMember $from, VicobaMember $to, float $amount, string $reason, int $userId): void
    {
        $this->change($group, function (Group $group) use ($from, $to, $amount, $reason, $userId): void {
            [$from, $to] = [$this->fresh($from), $this->fresh($to)];
            if ($from->id === $to->id || ! $to->is_active) {
                throw new \DomainException('Choose another active member to receive the shares.');
            }
            $this->sharesFree($group, $from, $amount);
            $from->update(['share_capital' => (float) $from->share_capital - $amount]);
            $to->update(['share_capital' => (float) $to->share_capital + $amount]);
            $move = $this->shareMove($group, $from, 'Given', $amount, $reason, $userId, $to);
            AuditLog::record('UPDATE', $move, $group->code, $from->name.' gave shares of TZS '.number_format($amount).' to '.$to->name);
        });
    }

    /** What the member owes in loans and fines is taken from their shares. The profit on those shares is lost. */
    public function useSharesForDebts(Group $group, VicobaMember $member, string $reason, int $userId): float
    {
        $loans = VicobaLoan::where('member_id', $member->id)->where('status', 'Open')->orderBy('id')->get();
        $fines = VicobaFine::where('member_id', $member->id)->where('status', 'Open')->get();
        $owedLoans = round((float) $loans->sum('balance'), 2);
        $owedFines = round($fines->sum(fn (VicobaFine $fine) => $fine->owed()), 2);
        $owed = round($owedLoans + $owedFines, 2);
        if ($owed <= 0) {
            return 0.0;
        }
        if ($owed > (float) $member->share_capital) {
            throw new \DomainException("{$member->name} owes TZS ".number_format($owed).', more than the shares of TZS '.number_format((float) $member->share_capital).'. Collect the difference first, or write the loan off.');
        }

        $finesFund = $group->config['fines_to'];
        if ($finesFund === 'social_fund' && $owedFines > (float) $group->loan_fund) {
            throw new \DomainException('The loan fund has no cash to move the fines of '.$member->name.' to the social fund. Collect a loan first.');
        }

        $today = CarbonImmutable::today();
        $move = $this->shareMove($group, $member, 'Used', $owed, $reason, $userId);
        $principal = $this->loans->repay($loans, $owedLoans, $today, null, 'Paid with shares');
        foreach ($fines as $fine) {
            $this->fines->settle($fine, $fine->owed(), $today, null);
        }
        $this->entry($group, 'Share_Used', 'out', $owed, $member->name.': shares used to clear debts', $member, ['category' => self::NO_CASH]);
        if ($owedLoans > 0) {
            $this->entry($group, 'Loan_Returned', 'in', $owedLoans, 'Loan paid with shares', $member, ['category' => self::NO_CASH]);
        }
        if ($owedFines > 0) {
            $this->entry($group, 'Fine', 'in', $owedFines, 'Fines paid with shares', $member, ['fund' => $finesFund, 'category' => self::NO_CASH]);
            if ($finesFund === 'social_fund') {
                $group->decrement('loan_fund', $owedFines);
                $group->increment('social_fund', $owedFines);
            }
        }
        $member->update(['share_capital' => round((float) $member->share_capital - $owed, 2)]);

        $this->journals->post($this->journals->vicobaMoney('vicoba_shares_used', $move->id, $group, $today->toDateString(), 'Debts of '.$member->name.' paid with shares', [
            JournalPoster::VICOBA_SHARES => $owed, JournalPoster::VICOBA_LOANS => -$principal,
            JournalPoster::VICOBA_SURPLUS => -($owedLoans - $principal + ($finesFund === 'loan_fund' ? $owedFines : 0)),
            JournalPoster::VICOBA_SOCIAL_FUND => $finesFund === 'social_fund' ? -$owedFines : 0.0,
        ], $userId));

        return $owed;
    }

    /** A member goes: debts are taken from the shares, the rest is paid at the price it was bought for. */
    public function leave(Group $group, VicobaMember $member, string $reason, int $userId): float
    {
        return $this->change($group, function (Group $group) use ($member, $reason, $userId): float {
            $member = $this->fresh($member);
            $this->useSharesForDebts($group, $member, 'Left the group', $userId);
            $paid = (float) $member->share_capital;
            if ($paid > 0) {
                $this->payShares($group->refresh(), $member, $paid, 'Left the group: '.$reason, $userId);
            }
            $member->update(['is_active' => false, 'left_at' => today(), 'role' => 'Member']);
            $group->terms()->where('member_id', $member->id)->whereNull('ended_on')->update(['ended_on' => today()]);
            $group->loanRequests()->where('member_id', $member->id)->whereIn('status', ['Waiting', 'Approved'])->update(['status' => 'Cancelled', 'decision_note' => 'Left the group']);
            AuditLog::record('UPDATE', $member, $member->member_no, $member->name.' left '.$group->name.', paid TZS '.number_format($paid).': '.$reason);

            return $paid;
        }, false);
    }

    /** Money brought for a loan between meetings. */
    public function payLoan(VicobaLoan $loan, float $amount, CarbonImmutable $date, int $userId): void
    {
        $this->change($loan->group, function (Group $group) use ($loan, $amount, $date, $userId): void {
            $loan = $this->openLoan($loan);
            if ($amount > (float) $loan->balance) {
                throw new \DomainException('This loan owes only TZS '.number_format((float) $loan->balance).'.');
            }
            if ($date->lt($loan->disbursed_at)) {
                throw new \DomainException('The loan was given on '.$loan->disbursed_at->format('d M Y').', so it cannot be paid before that.');
            }
            $principal = $this->loans->repay(collect([$loan]), $amount, $date, null, 'Paid between meetings');
            $entry = $this->entry($group, 'Loan_Returned', 'in', $amount, $loan->loan_no.', paid between meetings', $loan->member, ['happened_on' => $date]);
            $group->increment('loan_fund', $amount);
            $this->journals->post($this->journals->vicobaMoney('vicoba_loan_payment', $entry->id, $group, $date->toDateString(), 'Payment of '.$loan->loan_no,
                [JournalPoster::CASH => $amount, JournalPoster::VICOBA_LOANS => -$principal, JournalPoster::VICOBA_SURPLUS => -($amount - $principal)], $userId));
            AuditLog::record('UPDATE', $loan, $loan->loan_no, 'Received TZS '.number_format($amount).' for '.$loan->loan_no);
        });
    }

    /** More weeks for a loan, with interest on what is still owed if the group asks for it. */
    public function moreTime(VicobaLoan $loan, int $weeks, bool $withInterest, string $reason): void
    {
        $this->change($loan->group, function (Group $group) use ($loan, $weeks, $withInterest, $reason): void {
            $loan = $this->openLoan($loan);
            $interest = $withInterest ? $this->loans->interest((float) $loan->balance, $weeks, $group->config) : 0.0;
            $term = $loan->term_weeks + $weeks;
            $payable = round((float) $loan->total_payable + $interest, 2);
            $loan->update([
                'term_weeks' => $term, 'due_at' => ($loan->due_at ?? $loan->disbursed_at)->copy()->addWeeks($weeks), 'interest_amount' => (float) $loan->interest_amount + $interest,
                'total_payable' => $payable, 'balance' => (float) $loan->balance + $interest, 'weekly_installment' => round($payable / $term, 2),
            ]);
            AuditLog::record('UPDATE', $loan, $loan->loan_no, $loan->loan_no.' got '.$weeks.' more weeks'.($interest > 0 ? ' and TZS '.number_format($interest).' more interest' : '').': '.$reason);
        });
    }

    /** A loan that will not come back. The principal is a loss that all members carry at the share-out. */
    public function writeOffLoan(VicobaLoan $loan, string $reason, int $userId): void
    {
        $this->change($loan->group, function (Group $group) use ($loan, $reason, $userId): void {
            $loan = $this->openLoan($loan);
            $principal = $this->loans->principalLeft($loan);
            $loan->update(['written_off' => $loan->balance, 'balance' => 0, 'status' => 'Written_Off', 'closed_at' => now()]);
            $this->journals->post($this->journals->vicobaMoney('vicoba_loan_write_off', $loan->id, $group, today()->toDateString(), $loan->loan_no.' written off',
                [JournalPoster::VICOBA_SURPLUS => $principal, JournalPoster::VICOBA_LOANS => -$principal], $userId));
            AuditLog::record('UPDATE', $loan, $loan->loan_no, 'Wrote off TZS '.number_format((float) $loan->written_off).' of '.$loan->loan_no.': '.$reason);
        });
    }

    /** Money brought for a fine between meetings. */
    public function payFine(VicobaFine $fine, float $amount, CarbonImmutable $date, int $userId): void
    {
        $this->change($fine->group, function (Group $group) use ($fine, $amount, $date, $userId): void {
            $fine = VicobaFine::whereKey($fine->id)->lockForUpdate()->firstOrFail();
            if ($amount > $fine->owed()) {
                throw new \DomainException('This fine owes only TZS '.number_format($fine->owed()).'.');
            }
            $fund = $group->config['fines_to'];
            $this->fines->settle($fine, $amount, $date, null);
            $entry = $this->entry($group, 'Fine', 'in', $amount, 'Fine paid: '.$fine->reason, $fine->member, ['fund' => $fund, 'happened_on' => $date]);
            $group->increment($fund, $amount);
            $this->journals->post($this->journals->vicobaMoney('vicoba_fine_payment', $entry->id, $group, $date->toDateString(), 'Fine paid by '.$fine->member->name,
                [JournalPoster::CASH => $amount, ($fund === 'loan_fund' ? JournalPoster::VICOBA_SURPLUS : JournalPoster::VICOBA_SOCIAL_FUND) => -$amount], $userId));
        });
    }

    public function waiveFine(VicobaFine $fine, string $reason): void
    {
        $this->change($fine->group, function () use ($fine, $reason): void {
            $fine = VicobaFine::whereKey($fine->id)->lockForUpdate()->firstOrFail();
            if ($fine->owed() <= 0) {
                throw new \DomainException('Nothing is owed on this fine.');
            }
            $fine->update(['status' => 'Waived', 'note' => $reason]);
            AuditLog::record('UPDATE', $fine, null, 'Let go a fine of '.$fine->member->name.' ('.$fine->reason.'): '.$reason);
        });
    }

    /**
     * Where a group that already runs stands on its first day in the system.
     *
     * @param  array<int, array{shares?: int|string|null, social?: float|string|null, loan?: float|string|null, weeks?: int|string|null}>  $members  Member id => what they have and owe.
     */
    public function open(Group $group, array $members, float $social, float $profit, CarbonImmutable $date, int $userId): void
    {
        $this->change($group, function (Group $group) use ($members, $social, $profit, $date, $userId): void {
            if ($group->fundLedger()->exists() || $group->meetings()->exists() || (float) $group->loan_fund !== 0.0 || (float) $group->social_fund !== 0.0) {
                throw new \DomainException('This group already has records here, so starting balances can no longer be entered.');
            }

            $value = (float) $group->config['share_value'];
            $shares = $loans = 0.0;
            foreach ($group->vicobaMembers()->with('client')->get() as $member) {
                $row = $members[$member->id] ?? [];
                $worth = round((int) ($row['shares'] ?? 0) * $value, 2);
                $lent = round((float) ($row['loan'] ?? 0), 2);
                $member->update(['share_capital' => $worth, 'social_fund' => round((float) ($row['social'] ?? 0), 2)]);
                if ($worth > 0) {
                    $this->entry($group, 'Share', 'in', $worth, 'Shares held at the start', $member, ['category' => 'Start', 'happened_on' => $date]);
                }
                if ($lent > 0) {
                    $this->loans->give($group, $member, $lent, $date, null, $userId, ['weeks' => (int) ($row['weeks'] ?? 0) ?: (int) $group->config['cycle_weeks'], 'interest' => 0.0, 'purpose' => 'Owed at the start']);
                    $this->entry($group, 'Loan_Given', 'out', $lent, 'Loan owed at the start', $member, ['category' => 'Start', 'happened_on' => $date]);
                }
                $shares += $worth;
                $loans += $lent;
            }

            $fund = round($shares + $profit - $loans, 2);
            if ($fund < 0) {
                throw new \DomainException('The loans are TZS '.number_format(-$fund).' more than the shares and the profit together. Check the figures.');
            }
            if ($shares + $profit + $social <= 0) {
                throw new \DomainException('Write what at least one member has before saving.');
            }
            if ($social > 0) {
                $this->entry($group, 'Social_Fund', 'in', $social, 'Social fund at the start', null, ['fund' => 'social_fund', 'category' => 'Start', 'happened_on' => $date]);
            }
            if ($profit > 0) {
                $this->entry($group, 'Adjustment', 'in', $profit, 'Profit so far at the start', null, ['category' => 'Start', 'happened_on' => $date]);
            }

            $group->update(['loan_fund' => $fund, 'social_fund' => $social]);
            $this->journals->post($this->journals->vicobaMoney('vicoba_opening', $group->id, $group, $date->toDateString(), 'VICOBA balances at the start', [
                JournalPoster::CASH => $fund + $social, JournalPoster::VICOBA_LOANS => $loans, JournalPoster::VICOBA_SHARES => -$shares,
                JournalPoster::VICOBA_SOCIAL_FUND => -$social, JournalPoster::VICOBA_SURPLUS => -$profit,
            ], $userId));
            AuditLog::record('CREATE', $group, $group->code, 'Entered the starting balances of '.$group->name);
        });
    }

    private function payShares(Group $group, VicobaMember $member, float $amount, string $reason, int $userId): void
    {
        if ($amount > (float) $group->loan_fund) {
            throw new \DomainException('The loan fund has only TZS '.number_format((float) $group->loan_fund).' in cash; the rest is out in loans.');
        }
        $this->needBox($group, $amount);

        $move = $this->shareMove($group, $member, 'Withdrawn', $amount, $reason, $userId);
        $this->entry($group, 'Share_Withdrawn', 'out', $amount, $member->name.' took shares back', $member);
        $member->update(['share_capital' => round((float) $member->share_capital - $amount, 2)]);
        $group->decrement('loan_fund', $amount);
        $this->journals->post($this->journals->vicobaMoney('vicoba_share_withdrawal', $move->id, $group, today()->toDateString(), 'Shares paid back to '.$member->name,
            [JournalPoster::VICOBA_SHARES => $amount, JournalPoster::CASH => -$amount], $userId));
        AuditLog::record('UPDATE', $move, $group->code, 'Paid back shares of TZS '.number_format($amount).' to '.$member->name.': '.$reason);
    }

    /** Shares that stand behind a loan must stay. */
    private function sharesFree(Group $group, VicobaMember $member, float $amount): void
    {
        if ($amount > (float) $member->share_capital) {
            throw new \DomainException($member->name.' has shares of only TZS '.number_format((float) $member->share_capital).'.');
        }
        $owed = (float) $member->loans()->where('status', 'Open')->sum('balance');
        $multiple = (float) $group->config['max_loan_multiple'];
        if ($owed > 0 && $multiple > 0 && $owed > ((float) $member->share_capital - $amount) * $multiple) {
            throw new \DomainException($member->name.' owes TZS '.number_format($owed).', and the shares left would be too few for that loan.');
        }
    }

    private function shareMove(Group $group, VicobaMember $member, string $type, float $amount, string $reason, int $userId, ?VicobaMember $to = null): VicobaShareMove
    {
        return VicobaShareMove::create(['institution_id' => $group->institution_id, 'group_id' => $group->id, 'member_id' => $member->id, 'to_member_id' => $to?->id,
            'type' => $type, 'amount' => $amount, 'moved_on' => today(), 'reason' => $reason, 'created_by' => $userId]);
    }

    private function fresh(VicobaMember $member): VicobaMember
    {
        return VicobaMember::with('client')->whereKey($member->id)->lockForUpdate()->firstOrFail();
    }

    private function openLoan(VicobaLoan $loan): VicobaLoan
    {
        $loan = VicobaLoan::whereKey($loan->id)->lockForUpdate()->firstOrFail();

        return $loan->status === 'Open' ? $loan : throw new \DomainException('This loan is already closed.');
    }
}
