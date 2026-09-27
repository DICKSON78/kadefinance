<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\RepaymentSchedule;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Records a loan repayment and allocates it across schedules
 * (penalty -> fees -> interest -> principal), closing the loan when cleared.
 *
 * Shared by the manual repayment flow (LoanController::repay) and the
 * Clickpesa mobile-money webhook.
 */
class RepaymentService
{
    /**
     * @param  \DateTimeInterface|string  $paymentDate
     * @param  array{user_id?: int, username?: string}  $actor  Overrides the audit actor (defaults to the authenticated user; use 'system' style actors for webhook-driven payments).
     */
    public function record(
        Loan $loan,
        float $amount,
        $paymentDate,
        string $method,
        ?string $notes = null,
        ?int $createdBy = null,
        array $actor = [],
    ): LoanRepayment {
        $amount = round($amount, 0);
        $paymentDate = Carbon::parse($paymentDate);
        $createdBy = $createdBy ?? Auth::id();

        return DB::transaction(function () use ($loan, $amount, $paymentDate, $method, $notes, $createdBy, $actor) {
            $pendingSchedules = $loan->schedules()
                ->whereIn('status', ['Pending', 'Partially_Paid'])
                ->orderBy('due_date')->get();

            $receipt = 'RCP-' . str_pad((LoanRepayment::max('id') ?? 0) + 1, 6, '0', STR_PAD_LEFT);
            $remaining = $amount;
            $alloc = ['principal' => 0, 'interest' => 0, 'fees' => 0, 'penalty' => 0];

            foreach ($pendingSchedules as $schedule) {
                if ($remaining <= 0) {
                    break;
                }

                $duePenalty = 0;
                if ($schedule->due_date && $schedule->due_date->lt($paymentDate)) {
                    $daysLate = abs($paymentDate->copy()->startOfDay()->diffInDays($schedule->due_date->copy()->startOfDay()));
                    $duePenalty = round($schedule->principal * (($loan->product?->penalty_rate ?? 0) / 100) * max(0, $daysLate) / 30, 0);
                }

                $dueInterest = $schedule->interest - $schedule->paid_interest;
                $dueFees = $schedule->fees - $schedule->paid_fees;
                $duePrincipal = $schedule->principal - $schedule->paid_principal;

                // Allocate: penalty -> fees -> interest -> principal
                if ($remaining > 0 && $duePenalty > 0) {
                    $take = min($remaining, $duePenalty);
                    $alloc['penalty'] += $take;
                    $schedule->paid_penalty += $take;
                    $remaining -= $take;
                }
                if ($remaining > 0 && $dueFees > 0) {
                    $take = min($remaining, $dueFees);
                    $alloc['fees'] += $take;
                    $schedule->paid_fees += $take;
                    $remaining -= $take;
                }
                if ($remaining > 0 && $dueInterest > 0) {
                    $take = min($remaining, $dueInterest);
                    $alloc['interest'] += $take;
                    $schedule->paid_interest += $take;
                    $remaining -= $take;
                }
                if ($remaining > 0 && $duePrincipal > 0) {
                    $take = min($remaining, $duePrincipal);
                    $alloc['principal'] += $take;
                    $schedule->paid_principal += $take;
                    $remaining -= $take;
                }

                $schedule->paid_total = $schedule->paid_principal + $schedule->paid_interest + $schedule->paid_fees + $schedule->paid_penalty;
                $schedule->balance = max(0, $schedule->total - $schedule->paid_total);
                $schedule->status = $schedule->balance <= 0 ? 'Paid'
                    : ($schedule->paid_total > 0 ? 'Partially_Paid' : 'Pending');
                if ($schedule->balance <= 0) {
                    $schedule->paid_at = now();
                }
                $schedule->save();
            }

            $repayment = LoanRepayment::create([
                'loan_id' => $loan->id,
                'payment_no' => $receipt,
                'payment_date' => $paymentDate->toDateString(),
                'amount' => $amount,
                'principal' => $alloc['principal'],
                'interest' => $alloc['interest'],
                'fees' => $alloc['fees'],
                'penalty' => $alloc['penalty'],
                'payment_method' => $method,
                'notes' => $notes,
                'created_by' => $createdBy,
            ]);

            if ($loan->outstandingBalance <= 0) {
                $loan->update([
                    'status' => 'Paid',
                    'closed_date' => now()->toDateString(),
                ]);
            }

            AuditLog::create([
                'user_id' => $actor['user_id'] ?? $createdBy,
                'username' => $actor['username'] ?? (Auth::user()?->username ?? 'system'),
                'action' => 'REPAY',
                'entity_type' => 'Loan',
                'entity_id' => $loan->id,
                'entity_code' => $loan->loan_no,
                'summary' => 'Repayment TZS ' . number_format($amount, 2),
                'institution_id' => $loan->institution_id,
            ]);

            return $repayment;
        });
    }
}