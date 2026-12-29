<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FundingPartner;
use App\Models\Loan;
use App\Models\PartnerClaim;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A partner that brings or shares loans can promise to carry the first losses on them, up to a part of what
 * we lent. Claimed money is held until the loan is written off, or given back when the borrower pays after all.
 */
class LossCover
{
    public function __construct(private readonly JournalPoster $journals) {}

    /** What the partner still stands for. */
    public function left(FundingPartner $partner): float
    {
        $lent = $partner->loans()->withoutGlobalScopes()->whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off'])->get()->sum(fn (Loan $loan) => (float) $loan->disbursed_amount - $loan->partnerPrincipal((float) $loan->disbursed_amount));

        return round(max(0, $lent * (float) $partner->cover_pct / 100 - (float) $partner->claims()->whereIn('status', [PartnerClaim::HELD, PartnerClaim::USED])->sum('amount')), 2);
    }

    /** @return Collection<int, Loan> Loans late for long enough, and not claimed yet. */
    public function claimable(FundingPartner $partner): Collection
    {
        if ((float) $partner->cover_pct <= 0) {
            return collect();
        }

        return $partner->loans()->with('client')->whereIn('status', ['Disbursed', 'Active'])->whereNotIn('id', $partner->claims()->where('status', PartnerClaim::HELD)->select('loan_id'))->get()
            ->filter(fn (Loan $loan) => $loan->daysOverdue() >= $partner->cover_days && $this->ours($loan) > 0)->values();
    }

    /** The principal of a loan that is ours to lose. */
    public function ours(Loan $loan): float
    {
        return round((float) $loan->outstanding_principal - $loan->partnerPrincipal((float) $loan->outstanding_principal), 2);
    }

    public function claim(FundingPartner $partner, Loan $loan, int $userId): PartnerClaim
    {
        return DB::transaction(function () use ($partner, $loan, $userId): PartnerClaim {
            $partner = FundingPartner::whereKey($partner->id)->lockForUpdate()->firstOrFail();
            if (! $this->claimable($partner)->contains('id', $loan->id)) {
                throw new \DomainException('This loan cannot be claimed: it must be '.$partner->cover_days.' days late or more, and not claimed already.');
            }
            $amount = min($this->ours($loan), $this->left($partner));
            if ($amount <= 0) {
                throw new \DomainException('Everything '.$partner->name.' stands for was already claimed.');
            }
            $claim = PartnerClaim::create(['institution_id' => $partner->institution_id, 'funding_partner_id' => $partner->id, 'loan_id' => $loan->id, 'amount' => $amount, 'claimed_on' => today()->toDateString(), 'status' => PartnerClaim::HELD, 'created_by' => $userId]);
            $this->journals->post($this->journals->partnerClaim($claim));
            AuditLog::record('CLAIM', $loan, $loan->loan_no, 'Loss cover of TZS '.number_format($amount).' claimed from '.$partner->name);

            return $claim;
        });
    }

    /** Follows the loan: a loss uses the money, a borrower who pays sends it back. */
    public function follow(PartnerClaim $claim, Carbon $on): void
    {
        DB::transaction(function () use ($claim, $on): void {
            $claim = PartnerClaim::withoutGlobalScopes()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            $loan = Loan::withoutGlobalScopes()->findOrFail($claim->loan_id);
            if ($claim->status === PartnerClaim::USED && $loan->status !== 'Written_Off') {
                $this->journals->undo('partner_claim_used', $claim->id, 'The write-off was taken back', null);
                $claim->update(['status' => PartnerClaim::HELD, 'ended_on' => null]);
            }
            $next = match (true) {
                $claim->status !== PartnerClaim::HELD => null,
                $loan->status === 'Written_Off' => PartnerClaim::USED,
                $loan->status === 'Paid' || $loan->daysOverdue($on) === 0 => PartnerClaim::RETURNED,
                default => null,
            };
            if ($next) {
                $claim->update(['status' => $next, 'ended_on' => $on->toDateString()]);
                $type = $next === PartnerClaim::USED ? 'partner_claim_used' : 'partner_claim_returned';
                $this->journals->post($this->journals->partnerClaimEnd($claim, $type), again: $this->journals->isUndone($type, $claim->id));
                AuditLog::record('CLAIM', $loan, $loan->loan_no, 'Loss cover of TZS '.number_format($claim->amount).($next === PartnerClaim::USED ? ' used for the loss' : ' goes back to the partner'));
            }
        });
    }
}
