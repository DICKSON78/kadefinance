<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ClientRefund;
use App\Models\Loan;
use App\Models\LoanPause;
use App\Models\LoanRecovery;
use App\Models\LoanRepayment;
use App\Models\RepaymentSchedule;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Freezing a loan, taking a write-off back, and the deposit a borrower left with us. */
class LoanCare
{
    public function __construct(private readonly JournalPoster $journals, private readonly RepaymentService $repayments) {}

    /** From this day the loan earns no interest and no late charges, for as long as a dispute, an illness or a court case lasts. */
    public function freeze(Loan $loan, Carbon $date, string $reason): void
    {
        $problem = match (true) {
            ! in_array($loan->status, ['Disbursed', 'Active'], true) => 'Only a running loan can be frozen.',
            $loan->frozen_on !== null => 'This loan is already frozen.',
            $loan->repayments()->whereDate('payment_date', '>', $date)->exists() => 'A payment was recorded after that day. Choose a later one.',
            default => null,
        };
        if ($problem) {
            throw new \DomainException($problem);
        }
        DB::transaction(function () use ($loan, $date, $reason): void {
            $loan->update(['frozen_on' => $date->toDateString(), 'freeze_reason' => $reason]);
            AuditLog::record('FREEZE', $loan, $loan->loan_no, 'Frozen from '.$date->format('d M Y').': '.$reason);
        });
    }

    /** The installments move on by the days the loan was frozen, so nothing became late in that time. */
    public function unfreeze(Loan $loan, int $userId): void
    {
        DB::transaction(function () use ($loan, $userId): void {
            $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            if (! $loan->frozen_on) {
                throw new \DomainException('This loan is not frozen.');
            }
            $from = $loan->frozen_on->copy();
            $days = (int) $from->diffInDays(today());
            $reason = 'Frozen: '.$loan->freeze_reason;
            $loan->update(['frozen_on' => null, 'freeze_reason' => null]);
            if ($days > 0 && $loan->schedules()->where('balance', '>', 0)->whereDate('due_date', '>=', $from)->exists()) {
                $this->repayments->pause(new LoanPause(['loan_id' => $loan->id, 'starts_on' => $from->toDateString(), 'length' => $days, 'unit' => 'days', 'interest' => LoanPause::FREE, 'reason' => mb_substr($reason, 0, 255)]), $userId);
            }
            AuditLog::record('UNFREEZE', $loan, $loan->loan_no, "Running again after {$days} days");
        });
    }

    /** The borrower was found, or the loan was written off by mistake. It runs again with what was owed then. */
    public function undoWriteOff(Loan $loan, string $reason, int $userId): void
    {
        DB::transaction(function () use ($loan, $reason, $userId): void {
            $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            if ($loan->status !== 'Written_Off') {
                throw new \DomainException('This loan is not written off.');
            }
            if (LoanRecovery::where('loan_id', $loan->id)->standing()->exists()) {
                throw new \DomainException('Money was already recovered on this loan as income. Reverse those receipts first, then record them as payments.');
            }
            $loan->schedules()->where('status', 'Written_Off')->get()->each(fn (RepaymentSchedule $row) => $row->update(['status' => $row->paid_total > 0 ? 'Partially_Paid' : 'Pending']));
            $loan->update(['status' => 'Disbursed', 'written_off_at' => null, 'written_off_amount' => 0, 'write_off_reason' => null, 'written_off_by' => null, 'is_non_accrual' => $loan->daysOverdue() >= 90]);
            $this->journals->undo('loan_write_off', $loan->id, $reason, $userId);
            AuditLog::record('UNDO_WRITE_OFF', $loan, $loan->loan_no, 'Write-off taken back: '.$reason);
            app(Webhooks::class)->loan('loan.write_off_reversed', $loan);
        });
    }

    /** What is left of the borrower's deposit. */
    public function deposit(Loan $loan): float
    {
        if ((float) $loan->security_deposit <= 0 || ! $loan->disbursement_date) {
            return 0.0;
        }

        return round((float) $loan->security_deposit
            - (float) LoanRepayment::withoutGlobalScopes()->whereNull('reversed_at')->where('loan_id', $loan->id)->where('payment_method', JournalPoster::FROM_DEPOSIT)->sum('amount')
            - (float) LoanRecovery::withoutGlobalScopes()->standing()->where('loan_id', $loan->id)->where('payment_method', JournalPoster::FROM_DEPOSIT)->sum('amount')
            - (float) ClientRefund::withoutGlobalScopes()->whereNull('reversed_at')->where('loan_id', $loan->id)->where('from_deposit', true)->sum('amount'), 2);
    }

    /** The deposit pays what is late, or what is left of a written-off loan. */
    public function useDeposit(Loan $loan, float $amount, int $userId): void
    {
        DB::transaction(function () use ($loan, $amount, $userId): void {
            $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            if ($amount > $most = $this->mayUse($loan)) {
                throw new \DomainException('At most TZS '.number_format($most).' of the deposit can be used now.');
            }
            $loan->status === 'Written_Off'
                ? app(Recoveries::class)->record($loan, $amount, today(), JournalPoster::FROM_DEPOSIT, 'From the deposit', $userId)
                : $this->repayments->record($loan, $amount, today(), JournalPoster::FROM_DEPOSIT, 'From the deposit', $userId);
        });
    }

    public function mayUse(Loan $loan): float
    {
        $due = match (true) {
            $loan->status === 'Written_Off' => app(Recoveries::class)->left($loan),
            in_array($loan->status, ['Disbursed', 'Active'], true) => max($this->isLast($loan) ? $this->repayments->payoffAmount($loan, today()) : 0, ceil((float) $loan->schedules()->whereDate('due_date', '<', today())->sum('balance'))),
            default => 0.0,
        };

        return floor(min($due, $this->deposit($loan)));
    }

    /** When only the last installment is open the deposit may clear it, even before it is late. */
    private function isLast(Loan $loan): bool
    {
        return $loan->schedules()->where('balance', '>', 0)->count() === 1;
    }
}
