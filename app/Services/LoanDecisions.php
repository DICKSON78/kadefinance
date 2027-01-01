<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\LoanDecision;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Says yes to a loan application, whether one person decides or the last of several signs. */
class LoanDecisions
{
    public function __construct(private readonly LoanApplications $applications, private readonly LendingLimits $limits) {}

    /**
     * @param  ?float  $amount  Less than was asked for, or null for the amount on the application.
     *
     * @throws \DomainException
     */
    public function approve(Loan $loan, User $user, ?float $amount, ?string $note): float
    {
        Stamp::ensureUploaded((int) $loan->institution_id);
        if ($loan->product?->requires_collateral && ! $loan->collaterals()->where('status', 'Active')->exists()) {
            throw new \DomainException('This product requires collateral. Register it on the loan before approving.');
        }
        app(ExtraForms::class)->ensure('loan.approve', $loan->client, $loan);

        $amount ??= (float) ($loan->approved_amount ?? $loan->applied_amount);
        if ($user->approval_limit !== null && $amount > $user->approval_limit) {
            throw new \DomainException('You may approve up to TZS '.number_format($user->approval_limit).'. Ask someone with a higher limit.');
        }

        DB::transaction(function () use ($loan, $amount, $note, $user): void {
            if ($amount !== (float) $loan->approved_amount) {
                $this->applications->ensureWithinProduct($loan->product, $amount, (int) $loan->tenor);
                $loan->update(['approved_amount' => $amount, ...$this->applications->fees($loan->product, $amount, $loan->insurance_choice)]);
                $this->applications->noteCharges($loan, $user->id);
                app(LoanSchedules::class)->build($loan, $amount);
                $loan->load('schedules');
            }
            $this->ensureAffordable($loan, $user, $note);
            $this->ensureWithinLimits($loan, $amount, $user, $note);

            $loan->update(['status' => 'Approved', 'approval_date' => now()->toDateString(), 'approved_by' => $user->id, 'approval_note' => $note]);
            AuditLog::record('APPROVE', $loan, $loan->loan_no, 'Loan approved, TZS '.number_format($amount).(filled($note) ? ': '.$note : ''));
            app(DecisionRecords::class)->keep($loan, LoanDecision::APPROVED, $user, $note);
            app(Webhooks::class)->loan('loan.approved', $loan);
        });

        return $amount;
    }

    /** The product may cap the share of the client's spare money an installment takes. A director may go above it, in writing. */
    private function ensureAffordable(Loan $loan, User $user, ?string $note): void
    {
        $limit = (float) $loan->product?->max_installment_share;
        $share = $limit > 0 ? $loan->installmentShare() : 0.0;

        if ($limit <= 0 || ($share !== null && $share <= $limit) || ($user->isAdministrator() && filled($note))) {
            return;
        }

        $problem = $share === null
            ? "The client's monthly income is not recorded, so the installment cannot be checked."
            : 'The installment of TZS '.number_format($loan->monthlyInstallment()).' a month '.($loan->monthlyCapacity() > 0 ? 'takes '.round($share).'% of what the client keeps; the product allows '.$limit.'%.' : 'is more than the client keeps after living costs.');

        throw new \DomainException($problem.($user->isAdministrator() ? ' Write a reason to approve it anyway.' : ' A director can approve it with a reason.'));
    }

    /** Too much debt, too little collateral or savings behind it: a director may go on, in writing. */
    private function ensureWithinLimits(Loan $loan, float $amount, User $user, ?string $note): void
    {
        if ($loan->client && $problem = app(ClientProfile::class)->whyNot($loan->client)) {
            throw new \DomainException($problem);
        }
        if ($problem = app(LoanLadder::class)->whyNot($loan, $amount)) {
            throw new \DomainException($problem);
        }
        if ($refused = $this->limits->refusals($loan, $amount)) {
            throw new \DomainException('Your rules refuse this loan. '.implode(' ', $refused));
        }
        $problems = $this->limits->problems($loan, $amount);
        if ($problems !== [] && ! ($user->isAdministrator() && filled($note))) {
            throw new \DomainException(implode(' ', $problems).($user->isAdministrator() ? ' Write a reason to approve it anyway.' : ' A director can approve it with a reason.'));
        }
    }
}
