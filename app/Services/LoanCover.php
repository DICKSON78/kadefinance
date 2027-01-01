<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Loan;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Whose insurance covers a loan. A lender may not tie its own insurance to a loan (regulation 11(2), GN 884 of 2019), so
 * the borrower agrees to it or brings a policy of their own.
 */
class LoanCover
{
    public const OURS = 'Ours';

    public const OWN = 'Own';

    /** The paper that proves their own policy. */
    public const PAPER = 'Own insurance policy';

    private const OPEN = ['Pending', 'Approved_Level1', 'Approved'];

    public function __construct(private readonly LoanApplications $applications) {}

    public function asks(Loan $loan): bool
    {
        return (float) $loan->product?->insurance_pct > 0;
    }

    public function mayChoose(Loan $loan): bool
    {
        return $this->asks($loan) && in_array($loan->status, self::OPEN, true);
    }

    /** @param  array{own_insurer?: ?string, own_policy_no?: ?string, own_policy_until?: ?string}  $policy */
    public function choose(Loan $loan, string $choice, array $policy, ?UploadedFile $file, int $userId): void
    {
        if (! $this->mayChoose($loan)) {
            throw new DomainException('The insurance is chosen before the loan is paid out.');
        }
        DB::transaction(function () use ($loan, $choice, $policy, $file, $userId): void {
            $isOwn = $choice === self::OWN;
            $loan->update([
                'insurance_choice' => $choice, 'insurance_chosen_at' => now(), 'insurance_chosen_by' => $userId,
                'insurance_fee' => $this->applications->fees($loan->product, (float) $loan->approved_amount, $choice)['insurance_fee'],
                'own_insurer' => $isOwn ? $policy['own_insurer'] : null, 'own_policy_no' => $isOwn ? $policy['own_policy_no'] : null, 'own_policy_until' => $isOwn ? $policy['own_policy_until'] : null,
            ]);
            if ($isOwn && $file) {
                Document::attach($loan, $file, self::PAPER);
            }
            AuditLog::record('UPDATE', $loan, $loan->loan_no, $isOwn ? "The borrower brings their own insurance: {$loan->own_insurer}, {$loan->own_policy_no}" : 'The borrower agreed to our insurance, TZS '.number_format((float) $loan->insurance_fee));
            // Whoever signed saw another amount.
            app(Signings::class)->refresh('loan', $loan);
        });
    }

    public function ensureChosen(Loan $loan): void
    {
        if ($this->asks($loan) && $loan->insurance_choice === null) {
            throw new DomainException('Ask the borrower about the insurance first: they agree to ours, or bring their own policy. It is on the page of the loan.');
        }
        if ($loan->insurance_choice === self::OWN && $loan->own_policy_until?->isPast() && ! $loan->own_policy_until->isToday()) {
            throw new DomainException('The borrower\'s own policy ended on '.$loan->own_policy_until->format('d M Y').'. Ask for a new one.');
        }
    }

    /** What was paid for days that will not come, when a loan ends before its time. A claim that was paid used the cover up. */
    public function unused(Loan $loan): float
    {
        if ($loan->status !== 'Paid' || $loan->insurance_choice !== self::OURS || $loan->insurance_fee <= 0 || ! $loan->closed_date || ! $loan->maturity_date || ! $loan->disbursement_date || $loan->closed_date->gte($loan->maturity_date)) {
            return 0.0;
        }
        if ($loan->claims()->whereIn('status', ['Submitted', 'Approved', 'Paid'])->exists() || $loan->refunds()->whereNull('reversed_at')->where('from_insurance', true)->exists()) {
            return 0.0;
        }

        return floor((float) $loan->insurance_fee * $loan->closed_date->diffInDays($loan->maturity_date) / max(1, $loan->disbursement_date->diffInDays($loan->maturity_date)));
    }
}
