<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\LoanRecovery;
use App\Models\RepaymentSchedule;
use App\Support\ApiShape;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Money that comes in on a loan after it was written off. The debt still stands for the borrower,
 * but the books have already taken the loss, so what comes back is income.
 */
class Recoveries
{
    public function __construct(private readonly JournalPoster $journals) {}

    /** What the borrower owed when the loan was written off, with interest only up to that day (GN 679 of 2019, reg. 42). */
    public function owed(Loan $loan): float
    {
        $cancelled = $loan->schedules()->where('status', 'Written_Off')->get();
        if ($cancelled->isEmpty()) {
            return (float) $loan->written_off_amount;
        }

        return round(max(0, $cancelled->sum(fn (RepaymentSchedule $schedule) => $schedule->principal - $schedule->paid_principal + $schedule->fees - $schedule->paid_fees
            + $schedule->penalty - $schedule->paid_penalty + $schedule->interestEarnedBy(($loan->written_off_at ?? today())->copy()) - $schedule->paid_interest)), 2);
    }

    /** What may still be received, rounded up to a whole shilling. */
    public function left(Loan $loan): float
    {
        return ceil(max(0, $this->owed($loan) - (float) $loan->recoveries()->standing()->sum('amount')));
    }

    /** @param  array{savings_transaction_id?: int, reference?: ?string}  $links */
    public function record(Loan $loan, float $amount, Carbon $date, string $method, ?string $notes, ?int $userId, array $links = []): LoanRecovery
    {
        return DB::transaction(function () use ($loan, $amount, $date, $method, $notes, $userId, $links): LoanRecovery {
            $loan = Loan::withoutGlobalScopes()->whereKey($loan->id)->lockForUpdate()->firstOrFail();
            if ($loan->status !== 'Written_Off') {
                throw new \DomainException('This loan is not written off.');
            }
            if ($loan->written_off_at && $date->lt($loan->written_off_at)) {
                throw new \DomainException('The loan was written off on '.$loan->written_off_at->format('d M Y').'. The date must be that day or later.');
            }
            $amount = round($amount);
            if ($amount > $left = $this->left($loan)) {
                throw new \DomainException('Only TZS '.number_format($left).' is still owed on this loan.');
            }

            $links = ['reference' => RepaymentService::newReference($loan->institution_id, $links['reference'] ?? null)] + $links;
            $recovery = LoanRecovery::create([
                'institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'receipt_no' => 'REC-'.str_pad((string) ((LoanRecovery::withoutGlobalScopes()->max('id') ?? 0) + 1), 6, '0', STR_PAD_LEFT),
                'paid_on' => $date->toDateString(), 'amount' => $amount, 'partner_amount' => $loan->partnerPrincipal($amount), 'payment_method' => $method, 'notes' => $notes, 'created_by' => $userId, ...$links,
            ]);
            $this->journals->post($this->journals->recovery($loan, $recovery));
            AuditLog::record('RECOVER', $loan, $loan->loan_no, 'Received '.$recovery->receipt_no.' TZS '.number_format($amount).' on the written-off loan');
            app(Webhooks::class)->loan('loan.recovered', $loan, ['payment' => ApiShape::recovery($recovery)]);

            return $recovery;
        });
    }

    public function reverse(LoanRecovery $recovery, string $reason, int $userId): void
    {
        DB::transaction(function () use ($recovery, $reason, $userId): void {
            $recovery = LoanRecovery::whereKey($recovery->id)->lockForUpdate()->firstOrFail();
            if ($recovery->reversed_at) {
                throw new \DomainException('This payment has already been reversed.');
            }
            $recovery->update(['reversed_at' => now(), 'reversed_by' => $userId, 'reversal_reason' => $reason]);
            if ($recovery->savingsTransaction) {
                app(SavingsService::class)->returnLoanPayment($recovery->savingsTransaction, $reason, $userId);
            }
            if ($journal = $this->journals->existing('loan_recovery', $recovery->id)) {
                $this->journals->post($this->journals->reversal($journal, 'loan_recovery_reversal', $recovery->id, $reason, $userId));
            }
            AuditLog::record('REVERSE', $recovery->loan, $recovery->loan->loan_no, 'Reversed '.$recovery->receipt_no.' TZS '.number_format((float) $recovery->amount).': '.$reason);
        });
    }
}
