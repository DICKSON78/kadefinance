<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Group;
use App\Models\VicobaFine;
use App\Models\VicobaFundLedger;
use App\Models\VicobaLoan;
use App\Models\VicobaLoanRepayment;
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
        // One slip may pay for several things, but not twice for the same one.
        if (filled($more['reference'] ?? null) && $group->fundLedger()->where('reference', $more['reference'])->where('type', $type)->where('direction', $direction)->where('amount', $amount)->where('member_id', $member?->id)->exists()) {
            throw new \DomainException('TZS '.number_format($amount).' with the number '.$more['reference'].' is already written'.($member ? ' for '.$member->name : '').'.');
        }

        return VicobaFundLedger::create([
            'institution_id' => $group->institution_id, 'group_id' => $group->id, 'member_id' => $member?->id, 'client_id' => $member?->client_id,
            'type' => $type, 'direction' => $direction, 'amount' => $amount, 'note' => $note, 'cycle_number' => $group->cycle_number, ...$more,
        ]);
    }

    /** Where money lies, as an account of the books. */
    public static function account(string $place): string
    {
        return JournalPoster::VICOBA_PLACES[$place] ?? JournalPoster::MOBILE_MONEY;
    }

    /**
     * Money that comes to a place, or leaves it. What is in the box is what the group holds less what lies elsewhere,
     * so only the other places are written down. Called before the funds themselves change.
     *
     * @throws \DomainException when the place does not have it
     */
    public function place(Group $group, string $place, float $change): void
    {
        $held = $group->held($place);
        if ($change < 0 && -$change > $held) {
            throw new \DomainException(($place === 'box' ? 'The money box' : 'The '.strtolower(VicobaTransfer::PLACES[$place])).' has only TZS '.number_format(max(0, $held)).'. '
                .($place === 'box' ? 'Move money from the bank or phone account to the box first.' : 'Choose where the money really came from.'));
        }
        if ($place !== 'box') {
            $group->increment($place.'_money', $change);
        }
    }

    /** Nothing of this cycle can carry a day before it began. */
    private function inCycle(Group $group, CarbonImmutable $date): void
    {
        if ($group->cycle_started_at && $date->lt($group->cycle_started_at)) {
            throw new \DomainException('This cycle began on '.$group->cycle_started_at->format('d M Y').', so the date cannot be before that.');
        }
    }

    /**
     * What one shilling of shares is worth today: 1, or less when the group has lost money. Whoever takes shares out
     * bears their part of the loss, so that it does not fall on those who stay. The profit of a cycle waits for its end.
     */
    public function price(Group $group): float
    {
        $shares = (float) $group->vicobaMembers()->sum('share_capital');
        if ($shares <= 0) {
            return 1.0;
        }
        $lent = (float) $group->openVicobaLoans()->where('fund', 'loan_fund')->get()->sum(fn (VicobaLoan $loan) => $this->loans->principalLeft($loan));

        return max(0.0, min(1.0, ((float) $group->loan_fund + $lent - (float) $group->borrowed) / $shares));
    }

    /** All that the group owns: both funds and what members owe of the money lent to them. */
    public function assets(Group $group): float
    {
        return round((float) $group->loan_fund + (float) $group->social_fund + $group->openVicobaLoans()->get()->sum(fn (VicobaLoan $loan) => $this->loans->principalLeft($loan)), 2);
    }

    /** Help from the social fund. It is the group that decides, so it may be more than the member ever put in. */
    public function help(Group $group, VicobaMember $member, float $amount, string $reason, ?string $note, CarbonImmutable $date, int $userId, string $place = 'box', ?string $reference = null): void
    {
        $this->change($group, function (Group $group) use ($member, $amount, $reason, $note, $date, $userId, $place, $reference): void {
            $this->inCycle($group, $date);
            if ($amount > (float) $group->social_fund) {
                throw new \DomainException('Group social fund balance is only TZS '.number_format((float) $group->social_fund).'.');
            }
            $this->place($group, $place, -$amount);

            $own = min($amount, (float) $member->social_fund);
            $entry = $this->entry($group, 'Social_Fund_Out', 'out', $amount, $note ?: $reason, $member, ['fund' => 'social_fund', 'category' => $reason, 'happened_on' => $date, 'place' => $place, 'reference' => $reference, 'own_part' => $own]);
            $group->decrement('social_fund', $amount);
            $member->update(['social_fund' => round((float) $member->social_fund - $own, 2)]);
            $this->journals->post($this->journals->vicobaMoney('vicoba_social_payout', $entry->id, $group, $date->toDateString(), 'VICOBA social fund payout'.$this->withUs($place),
                [JournalPoster::VICOBA_SOCIAL_FUND => $amount, self::account($place) => -$amount], $userId));
            AuditLog::record('UPDATE', $entry, $group->code, 'Social fund of '.$group->name.': TZS '.number_format($amount).' to '.$member->name.' ('.$reason.')');
        }, false);
    }

    /**
     * Money that is not from a member at a meeting: income, gifts, costs, and loans the group itself takes.
     *
     * @param  float|null  $collateral  What the group puts behind a loan from a lender.
     */
    public function other(Group $group, string $fund, string $direction, float $amount, ?string $category, string $note, CarbonImmutable $date, int $userId, string $place = 'box', ?string $reference = null, ?float $collateral = null): void
    {
        $this->change($group, function (Group $group) use ($fund, $direction, $amount, $category, $note, $date, $userId, $place, $reference, $collateral): void {
            $this->inCycle($group, $date);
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
            } elseif ($borrowing) {
                $this->mayBorrow($group, $amount, (float) $collateral);
            }
            $signed = $direction === 'in' ? $amount : -$amount;
            $this->place($group, $place, $signed);

            $entry = $this->entry($group, 'Adjustment', $direction, $amount, $note, null, ['fund' => $fund, 'category' => $category, 'happened_on' => $date, 'place' => $place, 'reference' => $reference, 'collateral' => $borrowing && $direction === 'in' ? $collateral : null]);
            $group->increment($fund, $signed);
            if ($borrowing) {
                $group->increment('borrowed', $signed);
            }
            $this->journals->post($this->journals->vicobaMoney('vicoba_adjustment', $entry->id, $group, $date->toDateString(), 'VICOBA '.strtolower($category ?? 'fund adjustment').$this->withUs($place),
                [self::account($place) => $signed, JournalPoster::vicobaFund($fund, $category) => -$signed], $userId));
            AuditLog::record('UPDATE', $entry, $group->code, $group->name.': TZS '.number_format($amount).' '.$direction.', '.($category ? $category.', ' : '').$note);
        }, false);
    }

    /** Regulation 24(2)(b) of GN 678 of 2019: no more than the group owns, unless collateral covers the whole loan. */
    private function mayBorrow(Group $group, float $amount, float $collateral): void
    {
        $owed = round((float) $group->borrowed + $amount, 2);
        $assets = $this->assets($group);
        if ($owed > $assets && $owed > $collateral) {
            throw new \DomainException('The group would owe lenders TZS '.number_format($owed).' while all it owns is TZS '.number_format($assets).'. The law allows this only with collateral that covers the whole loan (regulation 24 of GN 678 of 2019). Write the value of the collateral.');
        }
    }

    /** The bank and phone accounts are where the money is kept; the funds themselves do not change. */
    public function move(Group $group, string $from, string $to, float $amount, CarbonImmutable $date, ?string $reference, ?string $note, int $userId): void
    {
        DB::transaction(function () use ($group, $from, $to, $amount, $date, $reference, $note, $userId): void {
            $group = Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            $this->inCycle($group, $date);
            if ($from === $to) {
                throw new \DomainException('Choose two different places.');
            }
            if (filled($reference) && VicobaTransfer::where('group_id', $group->id)->where('reference', $reference)->whereDate('moved_on', $date)->where('amount', $amount)->exists()) {
                throw new \DomainException('A move of TZS '.number_format($amount).' with the number '.$reference.' is already written for that day.');
            }
            if ($amount > $group->held($from)) {
                throw new \DomainException(VicobaTransfer::PLACES[$from].' has only TZS '.number_format(max(0, $group->held($from))).'.');
            }

            $transfer = VicobaTransfer::create(['institution_id' => $group->institution_id, 'group_id' => $group->id, 'from_place' => $from, 'to_place' => $to,
                'amount' => $amount, 'moved_on' => $date, 'reference' => $reference, 'note' => $note, 'created_by' => $userId]);
            $this->place($group, $from, -$amount);
            $this->place($group, $to, $amount);
            $this->journals->post($this->journals->vicobaMoney('vicoba_transfer', $transfer->id, $group, $date->toDateString(), 'VICOBA money moved, '.VicobaTransfer::PLACES[$from].' to '.VicobaTransfer::PLACES[$to].$this->withUs($from, $to),
                [self::account($to) => $amount, self::account($from) => -$amount], $userId));
            AuditLog::record('UPDATE', $transfer, $group->code, $group->name.': TZS '.number_format($amount).' moved, '.VicobaTransfer::PLACES[$from].' to '.VicobaTransfer::PLACES[$to]);
        });
    }

    private function withUs(string ...$places): string
    {
        return in_array('office', $places, true) ? ' ('.JournalPoster::VICOBA_WITH_US.')' : '';
    }

    /**
     * A member takes shares back during the cycle: at what they are worth that day, never more than was paid for them.
     *
     * @return float What was paid.
     */
    public function withdrawShares(Group $group, VicobaMember $member, float $amount, string $reason, int $userId, string $place = 'box', ?string $reference = null): float
    {
        return $this->change($group, function (Group $group) use ($member, $amount, $reason, $userId, $place, $reference): float {
            $member = $this->fresh($member);
            $this->sharesFree($group, $member, $amount);

            return $this->payShares($group, $member, $amount, $reason, $userId, $place, $reference);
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

    /**
     * What the member owes in loans and fines is taken from their shares. The profit on those shares is lost,
     * and after a loss it takes more shares to pay the same debt.
     *
     * @param  float|null  $price  What a shilling of shares is worth, when the whole group is being paid at one price.
     * @return float The shares that were used.
     */
    public function useSharesForDebts(Group $group, VicobaMember $member, string $reason, int $userId, ?float $price = null): float
    {
        $loans = VicobaLoan::where('member_id', $member->id)->where('status', 'Open')->orderBy('id')->get();
        $fines = VicobaFine::where('member_id', $member->id)->where('status', 'Open')->get();
        $owedLoans = round((float) $loans->sum('balance'), 2);
        $owedFines = round($fines->sum(fn (VicobaFine $fine) => $fine->owed()), 2);
        $owed = round($owedLoans + $owedFines, 2);
        if ($owed <= 0) {
            return 0.0;
        }
        $price ??= $this->price($group);
        $used = $price > 0 ? round($owed / $price, 2) : INF;
        $held = (float) $member->share_capital;
        if ($used > $held) {
            throw new \DomainException("{$member->name} owes TZS ".number_format($owed).', more than the shares of TZS '.number_format($held).($price < 1 ? ', which are worth TZS '.number_format($held * $price).' after the loss of the group' : '').'. Collect the difference first, or write the loan off.');
        }

        // What is owed to the social fund leaves the loan fund, where the money of the shares lies.
        $finesFund = $group->config['fines_to'];
        $owedToSocial = round((float) $loans->where('fund', 'social_fund')->sum('balance') + ($finesFund === 'social_fund' ? $owedFines : 0), 2);
        if ($owedToSocial > (float) $group->loan_fund) {
            throw new \DomainException('The loan fund has no cash to move what '.$member->name.' owes the social fund. Collect a loan first.');
        }

        $today = CarbonImmutable::today();
        $move = $this->shareMove($group, $member, 'Used', $used, $reason, $userId, null, round($used - $owed, 2));
        $paid = $this->loans->repay($loans, $owedLoans, $today, null, 'Paid with shares');
        foreach ($fines as $fine) {
            $this->fines->settle($fine, $fine->owed(), $today, null);
        }
        $this->entry($group, 'Share_Used', 'out', $owed, $member->name.': shares used to clear debts', $member, ['category' => self::NO_CASH]);
        foreach (['loan_fund' => $owedLoans - $paid['social'], 'social_fund' => $paid['social']] as $fund => $part) {
            if ($part > 0) {
                $this->entry($group, 'Loan_Returned', 'in', $part, 'Loan paid with shares', $member, ['fund' => $fund, 'category' => self::NO_CASH]);
            }
        }
        if ($owedFines > 0) {
            $this->entry($group, 'Fine', 'in', $owedFines, 'Fines paid with shares', $member, ['fund' => $finesFund, 'category' => self::NO_CASH]);
        }
        if ($owedToSocial > 0) {
            $group->decrement('loan_fund', $owedToSocial);
            $group->increment('social_fund', $owedToSocial);
        }
        $member->update(['share_capital' => round($held - $used, 2)]);

        $social = $paid['social_interest'] + ($finesFund === 'social_fund' ? $owedFines : 0);
        $this->journals->post($this->journals->vicobaMoney('vicoba_shares_used', $move->id, $group, $today->toDateString(), 'Debts of '.$member->name.' paid with shares', [
            JournalPoster::VICOBA_SHARES => $used, JournalPoster::VICOBA_LOANS => -$paid['principal'],
            JournalPoster::VICOBA_SOCIAL_FUND => -$social, JournalPoster::VICOBA_SURPLUS => -round($used - $paid['principal'] - $social, 2),
        ], $userId));

        return $used;
    }

    /**
     * A member goes: debts are taken from the shares, the rest is paid at what it is worth that day.
     *
     * @param  array{died_on: string, certificate: string, to?: ?string}|null  $death  The member died: the money goes to the heirs by their shares, or to whom the family sent.
     */
    public function leave(Group $group, VicobaMember $member, string $reason, int $userId, string $place = 'box', ?string $reference = null, ?array $death = null): float
    {
        return $this->change($group, function (Group $group) use ($member, $reason, $userId, $place, $reference, $death): float {
            $member = $this->fresh($member);
            $this->standsFree($group, $member);
            $price = $this->price($group);
            $this->useSharesForDebts($group, $member, 'Left the group', $userId, $price);
            $left = (float) $member->share_capital;
            $paid = $left > 0 ? $this->payShares($group->refresh(), $member, $left, 'Left the group: '.$reason, $userId, $place, $reference, $price, $death ? $this->receivers($member, $death) : []) : 0.0;
            $member->update(['is_active' => false, 'left_at' => today(), 'role' => 'Member']);
            $group->terms()->where('member_id', $member->id)->whereNull('ended_on')->update(['ended_on' => today()]);
            $group->loanRequests()->where('member_id', $member->id)->whereIn('status', ['Waiting', 'Approved'])->update(['status' => 'Cancelled', 'decision_note' => 'Left the group']);
            if ($death && $member->client && ! $member->client->died_on) {
                app(Estates::class)->record($member->client, ['died_on' => $death['died_on'], 'death_certificate_no' => $death['certificate']]);
            }
            AuditLog::record('UPDATE', $member, $member->member_no, $member->name.($death ? ' died and was taken out of ' : ' left ').$group->name.', paid TZS '.number_format($paid).': '.$reason);

            return $paid;
        }, false);
    }

    /**
     * @param  array{to?: ?string}  $death
     * @return list<array{string, float}> Name and part of a hundred.
     */
    private function receivers(VicobaMember $member, array $death): array
    {
        $heirs = $member->client?->heirs()->get() ?? collect();
        if ($heirs->isNotEmpty() && round((float) $heirs->sum('heir_share'), 2) === 100.0) {
            return $heirs->map(fn ($heir) => [$heir->full_name, (float) $heir->heir_share])->values()->all();
        }

        return filled($death['to'] ?? null) ? [[$death['to'], 100.0]] : throw new \DomainException('The heirs of '.$member->name.' are not written, or their shares do not come to 100%. Write them on the page of the client, or write who received the money for the family.');
    }

    /** Money brought for a loan between meetings. */
    public function payLoan(VicobaLoan $loan, float $amount, CarbonImmutable $date, ?int $userId, string $place = 'box', ?string $reference = null): void
    {
        $this->change($loan->group, function (Group $group) use ($loan, $amount, $date, $userId, $place, $reference): void {
            $this->inCycle($group, $date);
            $loan = $this->openLoan($loan);
            if ($amount > (float) $loan->balance) {
                throw new \DomainException('This loan owes only TZS '.number_format((float) $loan->balance).'.');
            }
            if ($date->lt($loan->disbursed_at)) {
                throw new \DomainException('The loan was given on '.$loan->disbursed_at->format('d M Y').', so it cannot be paid before that.');
            }
            $this->place($group, $place, $amount);
            $entry = $this->entry($group, 'Loan_Returned', 'in', $amount, $loan->loan_no.', paid between meetings', $loan->member, ['fund' => $loan->fund, 'happened_on' => $date, 'place' => $place, 'reference' => $reference, 'loan_id' => $loan->id]);
            $paid = $this->loans->repay(collect([$loan]), $amount, $date, null, 'Paid between meetings', $entry->id);
            $group->increment($loan->fund, $amount);
            $this->journals->post($this->journals->vicobaMoney('vicoba_loan_payment', $entry->id, $group, $date->toDateString(), 'Payment of '.$loan->loan_no.$this->withUs($place),
                [self::account($place) => $amount, JournalPoster::VICOBA_LOANS => -$paid['principal'], JournalPoster::vicobaFund($loan->fund) => -$paid['interest']], $userId));
            AuditLog::record('UPDATE', $loan, $loan->loan_no, 'Received TZS '.number_format($amount).' for '.$loan->loan_no);
        });
    }

    /** Money that came after all for a loan that was written off. It belongs to everybody, as the loss did. */
    public function recover(VicobaLoan $loan, float $amount, CarbonImmutable $date, int $userId, string $place = 'box', ?string $reference = null): void
    {
        $this->change($loan->group, function (Group $group) use ($loan, $amount, $date, $userId, $place, $reference): void {
            $this->inCycle($group, $date);
            $loan = VicobaLoan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            $left = round((float) $loan->written_off - (float) $loan->recovered, 2);
            if ($loan->status !== 'Written_Off' || $amount > $left) {
                throw new \DomainException($loan->status === 'Written_Off' ? 'Only TZS '.number_format($left).' of this loan was written off and has not come back.' : 'This loan was not written off.');
            }
            $this->place($group, $place, $amount);
            $entry = $this->entry($group, 'Loan_Recovered', 'in', $amount, $loan->loan_no.', came after it was written off', $loan->member, ['fund' => $loan->fund, 'happened_on' => $date, 'place' => $place, 'reference' => $reference, 'loan_id' => $loan->id]);
            $loan->update(['recovered' => (float) $loan->recovered + $amount]);
            $group->increment($loan->fund, $amount);
            $this->journals->post($this->journals->vicobaMoney('vicoba_loan_recovery', $entry->id, $group, $date->toDateString(), 'Came back of '.$loan->loan_no.$this->withUs($place),
                [self::account($place) => $amount, JournalPoster::vicobaFund($loan->fund) => -$amount], $userId));
            AuditLog::record('UPDATE', $loan, $loan->loan_no, 'TZS '.number_format($amount).' came back of '.$loan->loan_no.', which was written off');
        }, false);
    }

    /**
     * A loan for an emergency, given between meetings out of the social fund and without interest unless the rules ask for it.
     *
     * @param  list<int>  $guarantors
     */
    public function emergencyLoan(Group $group, VicobaMember $member, float $amount, int $weeks, string $purpose, array $guarantors, CarbonImmutable $date, int $userId, string $place = 'box', ?string $reference = null): VicobaLoan
    {
        return $this->change($group, function (Group $group) use ($member, $amount, $weeks, $purpose, $guarantors, $date, $userId, $place, $reference): VicobaLoan {
            $this->inCycle($group, $date);
            $member = $this->fresh($member);
            $rules = $group->config;
            if ((float) $rules['emergency_max'] <= 0) {
                throw new \DomainException('The rules of this group do not allow loans from the social fund. Write the largest one in the rules first.');
            }
            if ($amount > (float) $rules['emergency_max']) {
                throw new \DomainException('The rules allow at most TZS '.number_format((float) $rules['emergency_max']).' for an emergency.');
            }
            if ($weeks > (int) $rules['emergency_weeks']) {
                throw new \DomainException('The rules allow at most '.$rules['emergency_weeks'].' weeks for an emergency loan.');
            }
            if ($amount > (float) $group->social_fund) {
                throw new \DomainException('Group social fund balance is only TZS '.number_format((float) $group->social_fund).'.');
            }
            if ($member->loans()->where('status', 'Open')->where('fund', 'social_fund')->exists()) {
                throw new \DomainException($member->name.' has not finished an earlier emergency loan.');
            }
            $this->loans->endsInCycle($group, $date, $weeks);
            $this->loans->guarantorsStand($group, $guarantors);
            $this->place($group, $place, -$amount);

            $loan = $this->loans->give($group, $member, $amount, $date, null, $userId, ['weeks' => $weeks, 'purpose' => $purpose, 'guarantors' => $guarantors, 'fund' => 'social_fund', 'interest' => round($amount * (float) $rules['emergency_rate'] / 100, 2), 'rate' => (float) $rules['emergency_rate']]);
            $entry = $this->entry($group, 'Loan_Given', 'out', $amount, $loan->loan_no.', emergency loan', $member, ['fund' => 'social_fund', 'happened_on' => $date, 'place' => $place, 'reference' => $reference, 'loan_id' => $loan->id]);
            $group->decrement('social_fund', $amount);
            $this->journals->post($this->journals->vicobaMoney('vicoba_emergency_loan', $entry->id, $group, $date->toDateString(), 'Emergency loan '.$loan->loan_no.$this->withUs($place),
                [JournalPoster::VICOBA_LOANS => $amount, self::account($place) => -$amount], $userId));
            AuditLog::record('CREATE', $loan, $loan->loan_no, 'Emergency loan of TZS '.number_format($amount).' to '.$member->name.' from the social fund of '.$group->name);

            return $loan;
        });
    }

    /** More weeks for a loan, with interest on what is still owed if the group asks for it. */
    public function moreTime(VicobaLoan $loan, int $weeks, bool $withInterest, string $reason): void
    {
        $this->change($loan->group, function (Group $group) use ($loan, $weeks, $withInterest, $reason): void {
            $loan = $this->openLoan($loan);
            $this->loans->endsInCycle($group, CarbonImmutable::parse($loan->due_at ?? $loan->disbursed_at), $weeks);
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

    /** A loan that will not come back. The principal is a loss that all who hold shares carry from that day. */
    public function writeOffLoan(VicobaLoan $loan, string $reason, int $userId): void
    {
        $this->change($loan->group, function (Group $group) use ($loan, $reason, $userId): void {
            $loan = $this->openLoan($loan);
            $principal = $this->loans->principalLeft($loan);
            $loan->update(['written_off' => $loan->balance, 'balance' => 0, 'status' => 'Written_Off', 'closed_at' => now()]);
            $this->journals->post($this->journals->vicobaMoney('vicoba_loan_write_off', $loan->id, $group, today()->toDateString(), $loan->loan_no.' written off',
                [JournalPoster::vicobaFund($loan->fund) => $principal, JournalPoster::VICOBA_LOANS => -$principal], $userId), true);
            AuditLog::record('UPDATE', $loan, $loan->loan_no, 'Wrote off TZS '.number_format((float) $loan->written_off).' of '.$loan->loan_no.': '.$reason);
        });
    }

    /** A loan written off by mistake, or whose member began to pay again. */
    public function undoWriteOff(VicobaLoan $loan, string $reason, int $userId): void
    {
        $this->change($loan->group, function (Group $group) use ($loan, $reason, $userId): void {
            $loan = VicobaLoan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            if ($loan->status !== 'Written_Off') {
                throw new \DomainException('This loan was not written off.');
            }
            if ((float) $loan->recovered > 0) {
                throw new \DomainException('Money already came back for this loan. Take that back first.');
            }
            if ($loan->closed_at->lt($group->cycle_started_at ?? $group->created_at) || $this->pricedSince($group, $loan->closed_at)) {
                throw new \DomainException('Members were paid for their shares after this loss, so it stays. Write what the member brings as money that came back.');
            }
            $loan->update(['balance' => $loan->written_off, 'written_off' => 0, 'status' => 'Open', 'closed_at' => null]);
            $journal = $this->journals->newest('vicoba_loan_write_off', $loan->id);
            if ($journal) {
                $this->journals->post($this->journals->vicobaUndo($journal, 'vicoba_write_off_undo', $loan->id, $reason, $userId), true);
            }
            AuditLog::record('REVERSE', $loan, $loan->loan_no, 'Took the write-off of '.$loan->loan_no.' back: '.$reason);
        });
    }

    /** Money brought for a fine between meetings. */
    public function payFine(VicobaFine $fine, float $amount, CarbonImmutable $date, int $userId, string $place = 'box', ?string $reference = null): void
    {
        $this->change($fine->group, function (Group $group) use ($fine, $amount, $date, $userId, $place, $reference): void {
            $this->inCycle($group, $date);
            $fine = VicobaFine::whereKey($fine->id)->lockForUpdate()->firstOrFail();
            if ($amount > $fine->owed()) {
                throw new \DomainException('This fine owes only TZS '.number_format($fine->owed()).'.');
            }
            $fund = $group->config['fines_to'];
            $this->place($group, $place, $amount);
            $entry = $this->entry($group, 'Fine', 'in', $amount, 'Fine paid: '.$fine->reason, $fine->member, ['fund' => $fund, 'happened_on' => $date, 'place' => $place, 'reference' => $reference]);
            $this->fines->settle($fine, $amount, $date, null, $entry->id);
            $group->increment($fund, $amount);
            $this->journals->post($this->journals->vicobaMoney('vicoba_fine_payment', $entry->id, $group, $date->toDateString(), 'Fine paid by '.$fine->member->name.$this->withUs($place),
                [self::account($place) => $amount, JournalPoster::vicobaFund($fund) => -$amount], $userId));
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

            $group->update(['loan_fund' => $fund, 'social_fund' => $social, ...($group->cycle_started_at?->gt($date) ? ['cycle_started_at' => $date] : [])]);
            $this->journals->post($this->journals->vicobaMoney('vicoba_opening', $group->id, $group, $date->toDateString(), 'VICOBA balances at the start', [
                JournalPoster::VICOBA_PLACES['box'] => $fund + $social, JournalPoster::VICOBA_LOANS => $loans, JournalPoster::VICOBA_SHARES => -$shares,
                JournalPoster::VICOBA_SOCIAL_FUND => -$social, JournalPoster::VICOBA_SURPLUS => -$profit,
            ], $userId));
            AuditLog::record('CREATE', $group, $group->code, 'Entered the starting balances of '.$group->name);
        });
    }

    /** @param  list<array{string, float}>  $receivers  Who is paid instead of the member, and their part of a hundred. */
    private function payShares(Group $group, VicobaMember $member, float $amount, string $reason, int $userId, string $place, ?string $reference, ?float $price = null, array $receivers = []): float
    {
        $price ??= $this->price($group);
        // Whole shillings after a loss; what is left over stays with the group.
        $paid = $price >= 1 ? $amount : floor(round($amount * $price, 4));
        if ($paid > (float) $group->loan_fund) {
            throw new \DomainException('The loan fund has only TZS '.number_format((float) $group->loan_fund).' in cash; the rest is out in loans.');
        }
        $this->place($group, $place, -$paid);

        $first = null;
        $rest = $paid;
        $people = $receivers ?: [['', 100.0]];
        foreach ($people as $at => [$name, $share]) {
            $part = $at === count($people) - 1 ? $rest : floor($paid * $share / 100);
            $rest = round($rest - $part, 2);
            if ($part > 0) {
                $entry = $this->entry($group, 'Share_Withdrawn', 'out', $part, $name === '' ? $member->name.' took shares back' : 'Shares of '.$member->name.' paid to '.$name, $member, ['place' => $place, 'reference' => $reference]);
                $first ??= $entry;
            }
        }
        $move = $this->shareMove($group, $member, 'Withdrawn', $amount, $reason, $userId, null, round($amount - $paid, 2), count($people) === 1 ? $first?->id : null);
        $member->update(['share_capital' => round((float) $member->share_capital - $amount, 2)]);
        $group->decrement('loan_fund', $paid);
        $this->journals->post($this->journals->vicobaMoney('vicoba_share_withdrawal', $move->id, $group, today()->toDateString(), 'Shares paid back to '.$member->name.$this->withUs($place),
            [JournalPoster::VICOBA_SHARES => $amount, self::account($place) => -$paid, JournalPoster::VICOBA_SURPLUS => -round($amount - $paid, 2)], $userId));
        AuditLog::record('UPDATE', $move, $group->code, 'Paid TZS '.number_format($paid).' for shares of TZS '.number_format($amount).' to '.($receivers ? implode(', ', array_column($receivers, 0)).' for ' : '').$member->name.': '.$reason);

        return $paid;
    }

    /** Shares that stand behind a loan must stay, whether it is the member's own or one they guaranteed. */
    private function sharesFree(Group $group, VicobaMember $member, float $amount): void
    {
        if ($amount > (float) $member->share_capital) {
            throw new \DomainException($member->name.' has shares of only TZS '.number_format((float) $member->share_capital).'.');
        }
        $this->standsFree($group, $member);
        $owed = (float) $member->loans()->where('status', 'Open')->sum('balance');
        $multiple = (float) $group->config['max_loan_multiple'];
        if ($owed > 0 && $multiple > 0 && $owed > ((float) $member->share_capital - $amount) * $multiple) {
            throw new \DomainException($member->name.' owes TZS '.number_format($owed).', and the shares left would be too few for that loan.');
        }
    }

    /** Whoever guaranteed a loan stays with their shares until it is paid. */
    private function standsFree(Group $group, VicobaMember $member): void
    {
        $behind = $group->openVicobaLoans()->whereJsonContains('guarantors', $member->id)->with('member.client')->get();
        if ($behind->isNotEmpty()) {
            throw new \DomainException($member->name.' guaranteed '.$behind->map(fn (VicobaLoan $loan) => $loan->loan_no.' of '.$loan->member->name.' (TZS '.number_format((float) $loan->balance).' still owed)')->implode(', ').'. The shares stay until it is paid.');
        }
    }

    /** Whether shares were paid for, used or divided since: their price then counted on what stood in the records. */
    private function pricedSince(Group $group, \DateTimeInterface $when): bool
    {
        return VicobaShareMove::where('group_id', $group->id)->whereIn('type', ['Withdrawn', 'Used'])->where('created_at', '>=', $when)->exists()
            || $group->shareOuts()->where('created_at', '>=', $when)->exists();
    }

    private function shareMove(Group $group, VicobaMember $member, string $type, float $amount, string $reason, int $userId, ?VicobaMember $to = null, float $loss = 0.0, ?int $ledgerId = null): VicobaShareMove
    {
        return VicobaShareMove::create(['institution_id' => $group->institution_id, 'group_id' => $group->id, 'member_id' => $member->id, 'to_member_id' => $to?->id,
            'type' => $type, 'amount' => $amount, 'loss' => $loss, 'ledger_id' => $ledgerId, 'moved_on' => today(), 'cycle_number' => $group->cycle_number, 'reason' => $reason, 'created_by' => $userId]);
    }

    /** What the types of entries made between meetings were posted as in the books. */
    private const POSTED_AS = ['Loan_Returned' => 'vicoba_loan_payment', 'Loan_Recovered' => 'vicoba_loan_recovery', 'Loan_Given' => 'vicoba_emergency_loan', 'Fine' => 'vicoba_fine_payment',
        'Social_Fund_Out' => 'vicoba_social_payout', 'Adjustment' => 'vicoba_adjustment', 'Share_Withdrawn' => 'vicoba_share_withdrawal'];

    /** Whether an entry of the fund ledger is one that can be taken back by itself. A meeting is taken back as a whole. */
    public static function canUndo(VicobaFundLedger $entry): bool
    {
        return $entry->meeting_id === null && $entry->reversed_at === null && $entry->place !== 'office' && isset(self::POSTED_AS[$entry->type]) && ! in_array($entry->category, ['Start', self::NO_CASH], true);
    }

    /** Money written down wrongly between meetings goes back to where it was, with a journal of today. The entry stays to be seen. */
    public function undo(VicobaFundLedger $entry, string $reason, int $userId): void
    {
        $this->change($entry->group, function (Group $group) use ($entry, $reason, $userId): void {
            $entry = VicobaFundLedger::whereKey($entry->id)->lockForUpdate()->first();
            if (! $entry || ! self::canUndo($entry)) {
                throw new \DomainException('This was already taken back, or belongs to a meeting or a share-out.');
            }
            if ($entry->cycle_number !== $group->cycle_number || $group->shareOuts()->where('created_at', '>=', $entry->created_at)->exists()) {
                throw new \DomainException('The money of that cycle was shared out, so what is written in it stays.');
            }

            $amount = (float) $entry->amount;
            $back = $entry->direction === 'in' ? -$amount : $amount;
            if ($back < 0 && $amount > (float) $group->{$entry->fund}) {
                throw new \DomainException('This money was already used: the '.($entry->fund === 'loan_fund' ? 'loan' : 'social').' fund has only TZS '.number_format((float) $group->{$entry->fund}).'.');
            }
            $this->place($group, $entry->place, $back);

            $journalId = match ($entry->type) {
                'Loan_Returned' => $this->undoPayment($entry),
                'Loan_Recovered' => $entry->loan()->lockForUpdate()->firstOrFail()->decrement('recovered', $amount),
                'Loan_Given' => $this->undoLoan($entry),
                'Fine' => $this->fines->unsettle($entry),
                'Social_Fund_Out' => $entry->member?->increment('social_fund', (float) $entry->own_part),
                'Share_Withdrawn' => $this->undoWithdrawal($entry, $userId, $reason),
                default => $this->undoOther($group, $entry, $back),
            };
            $group->increment($entry->fund, $back);

            $journal = $this->journals->existing(self::POSTED_AS[$entry->type], $entry->type === 'Share_Withdrawn' ? $journalId : $entry->id);
            if ($journal) {
                $this->journals->post($this->journals->vicobaUndo($journal, 'vicoba_undo', $entry->id, $reason, $userId));
            }
            $entry->update(['reversed_at' => now(), 'reversed_by' => $userId, 'reversal_reason' => $reason]);
            AuditLog::record('REVERSE', $entry, $group->code, $group->name.': took back '.strtolower(str_replace('_', ' ', $entry->type)).' of TZS '.number_format($amount).' of '.$entry->happened_on->format('d M Y').' ('.$entry->note.'): '.$reason);
        }, false);
    }

    private function undoPayment(VicobaFundLedger $entry): null
    {
        $payment = VicobaLoanRepayment::where('ledger_id', $entry->id)->first() ?? throw new \DomainException('This payment was written before payments could be taken back.');
        $loan = VicobaLoan::whereKey($payment->loan_id)->lockForUpdate()->firstOrFail();
        if ($loan->status === 'Written_Off' || $loan->repayments()->where('id', '>', $payment->id)->exists()) {
            throw new \DomainException('Something was written on this loan after this payment. Take that back first.');
        }
        $loan->update(['balance' => (float) $loan->balance + (float) $payment->amount, 'interest_paid' => (float) $loan->interest_paid - (float) $payment->interest, 'status' => 'Open', 'closed_at' => null]);
        $payment->delete();

        return null;
    }

    private function undoLoan(VicobaFundLedger $entry): null
    {
        $loan = $entry->loan()->lockForUpdate()->firstOrFail();
        if ($loan->repayments()->exists() || $loan->status !== 'Open') {
            throw new \DomainException('Something was already paid on this loan. Take that back first.');
        }
        $entry->update(['loan_id' => null]);
        $loan->delete();

        return null;
    }

    private function undoWithdrawal(VicobaFundLedger $entry, int $userId, string $reason): int
    {
        $move = VicobaShareMove::where('ledger_id', $entry->id)->lockForUpdate()->first() ?? throw new \DomainException('This payment for shares went to several people, or is from before such payments could be taken back.');
        $member = $this->fresh($move->member);
        if (! $member->is_active) {
            throw new \DomainException($member->name.' has left the group. Take them back into it first.');
        }
        $member->update(['share_capital' => (float) $member->share_capital + (float) $move->amount]);
        $move->update(['reversed_at' => now(), 'reversed_by' => $userId, 'reversal_reason' => $reason]);

        return $move->id;
    }

    private function undoOther(Group $group, VicobaFundLedger $entry, float $back): null
    {
        if (in_array($entry->category, self::BORROWING, true)) {
            if ((float) $group->borrowed + $back < 0) {
                throw new \DomainException('Part of this loan was already paid back to the lender. Take that back first.');
            }
            $group->increment('borrowed', $back);
        }

        return null;
    }

    public function undoMove(VicobaTransfer $transfer, string $reason, int $userId): void
    {
        DB::transaction(function () use ($transfer, $reason, $userId): void {
            $group = Group::whereKey($transfer->group_id)->lockForUpdate()->firstOrFail();
            $transfer = VicobaTransfer::whereKey($transfer->id)->lockForUpdate()->first() ?? throw new \DomainException('This was already taken back.');
            $this->place($group, $transfer->to_place, -(float) $transfer->amount);
            $this->place($group, $transfer->from_place, (float) $transfer->amount);
            if ($journal = $this->journals->existing('vicoba_transfer', $transfer->id)) {
                $this->journals->post($this->journals->vicobaUndo($journal, 'vicoba_transfer_reversal', $transfer->id, $reason, $userId));
            }
            $transfer->update(['reversed_at' => now(), 'reversed_by' => $userId, 'reversal_reason' => $reason]);
            AuditLog::record('REVERSE', $transfer, $group->code, $group->name.': took back a move of TZS '.number_format((float) $transfer->amount).': '.$reason);
        });
    }

    /** Shares given to the wrong member go back to who had them. */
    public function undoGift(VicobaShareMove $move, string $reason, int $userId): void
    {
        $this->change($move->group, function (Group $group) use ($move, $reason, $userId): void {
            $move = VicobaShareMove::whereKey($move->id)->where('type', 'Given')->lockForUpdate()->first() ?? throw new \DomainException('This was already taken back.');
            [$from, $to] = [$this->fresh($move->member), $this->fresh($move->receiver)];
            if (! $from->is_active) {
                throw new \DomainException($from->name.' has left the group. Take them back into it first.');
            }
            if ($group->shareOuts()->where('created_at', '>=', $move->created_at)->exists()) {
                throw new \DomainException('The money of that cycle was shared out, so what is written in it stays.');
            }
            $this->sharesFree($group, $to, (float) $move->amount);
            $to->update(['share_capital' => (float) $to->share_capital - (float) $move->amount]);
            $from->update(['share_capital' => (float) $from->share_capital + (float) $move->amount]);
            $move->update(['reversed_at' => now(), 'reversed_by' => $userId, 'reversal_reason' => $reason]);
            AuditLog::record('REVERSE', $move, $group->code, 'Shares of TZS '.number_format((float) $move->amount).' went back from '.$to->name.' to '.$from->name.': '.$reason);
        });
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
