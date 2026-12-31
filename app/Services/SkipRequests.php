<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\LoanPause;
use App\Models\RepaymentSchedule;
use App\Models\SkipRequest;
use Illuminate\Support\Facades\DB;

/** Requests to skip one installment. Agreeing pauses the loan for one period, by the same rules as any pause. */
class SkipRequests
{
    public function __construct(private readonly RepaymentService $repayments) {}

    /** The installment that could be skipped: the next one that is not late. */
    public function next(Loan $loan): ?RepaymentSchedule
    {
        return in_array($loan->status, ['Disbursed', 'Active'], true) && ! $loan->frozen_on ? $loan->schedules()->where('balance', '>', 0)->whereDate('due_date', '>=', today())->orderBy('due_date')->first() : null;
    }

    public function whyNot(Loan $loan): ?string
    {
        return match (true) {
            ! $this->next($loan) => 'There is no coming installment to skip.',
            $loan->daysOverdue() > 0 => 'The loan is late. What is late must be paid first.',
            SkipRequest::where('loan_id', $loan->id)->where('status', SkipRequest::WAITING)->exists() => 'A request is already waiting for an answer.',
            default => null,
        };
    }

    public function ask(Loan $loan, string $reason, bool $byClient, ?int $userId): SkipRequest
    {
        if ($problem = $this->whyNot($loan)) {
            throw new \DomainException($problem);
        }
        $request = SkipRequest::create(['institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'due_on' => $this->next($loan)->due_date->toDateString(), 'reason' => $reason, 'status' => SkipRequest::WAITING, 'by_client' => $byClient, 'created_by' => $userId]);
        AuditLog::record('ASK', $loan, $loan->loan_no, 'Asked to skip the installment of '.$request->due_on->format('d M Y').': '.$reason);
        app(Alerts::class)->skipAsked($request);

        return $request;
    }

    /** @param  string  $interest  LoanPause::CHARGED or LoanPause::FREE for the time that is added. */
    public function decide(SkipRequest $request, bool $agreed, string $interest, ?string $answer, int $userId): void
    {
        DB::transaction(function () use ($request, $agreed, $interest, $answer, $userId): void {
            $request = SkipRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== SkipRequest::WAITING) {
                throw new \DomainException('This request was already answered.');
            }
            $pause = null;
            if ($agreed) {
                $loan = $request->loan;
                $pause = $this->repayments->pause(new LoanPause(['loan_id' => $loan->id, 'starts_on' => $request->due_on->toDateString(), 'length' => $loan->tenor_unit === 'fortnights' ? 2 : 1, 'unit' => ['fortnights' => 'weeks', 'weeks' => 'weeks', 'days' => 'days'][$loan->tenor_unit] ?? 'months', 'interest' => $interest, 'reason' => 'Skipped: '.$request->reason]), $userId);
            }
            $request->update(['status' => $agreed ? SkipRequest::AGREED : SkipRequest::REFUSED, 'loan_pause_id' => $pause?->id, 'decided_by' => $userId, 'decided_at' => now(), 'answer' => $answer]);
            AuditLog::record('ANSWER', $request->loan, $request->loan->loan_no, ($agreed ? 'Agreed' : 'Refused').' to skip the installment of '.$request->due_on->format('d M Y').($answer ? ': '.$answer : ''));
        });
    }
}
