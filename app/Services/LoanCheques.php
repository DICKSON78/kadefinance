<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\LoanCheque;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Cheques a borrower gives in advance. One pays the loan only when the bank has cleared it. */
class LoanCheques
{
    private const STEPS = [
        LoanCheque::HELD => [LoanCheque::BANKED, LoanCheque::RETURNED],
        LoanCheque::BANKED => [LoanCheque::CLEARED, LoanCheque::BOUNCED],
        LoanCheque::BOUNCED => [LoanCheque::BANKED, LoanCheque::RETURNED],
        LoanCheque::CLEARED => [], LoanCheque::RETURNED => [],
    ];

    /**
     * Cheques with following numbers, one for each month or week.
     *
     * @param  array{cheque_no: string, bank: string, amount: float|string, dated: string, count: int|string}  $data
     */
    public function receive(Loan $loan, array $data, int $userId): int
    {
        return DB::transaction(function () use ($loan, $data, $userId): int {
            if (! in_array($loan->status, ['Approved', 'Disbursed', 'Active'], true)) {
                throw new \DomainException('Cheques are taken for an approved or running loan.');
            }
            $first = $data['cheque_no'];
            for ($place = 0; $place < (int) $data['count']; $place++) {
                $number = $place === 0 ? $first : preg_replace_callback('/\d+$/', fn (array $end) => str_pad((string) ((int) $end[0] + $place), strlen($end[0]), '0', STR_PAD_LEFT), $first);
                if (LoanCheque::where('bank', $data['bank'])->where('cheque_no', $number)->exists() || ($place > 0 && $number === $first)) {
                    throw new \DomainException("Cheque {$number} of {$data['bank']} is already recorded.");
                }
                $day = Carbon::parse($data['dated']);
                $loan->cheques()->create(['institution_id' => $loan->institution_id, 'cheque_no' => $number, 'bank' => $data['bank'], 'amount' => $data['amount'], 'created_by' => $userId,
                    'dated' => ($loan->tenor_unit === 'weeks' ? $day->addWeeks($place) : $day->addMonthsNoOverflow($place))->toDateString()]);
            }
            AuditLog::record('CREATE', $loan, $loan->loan_no, $data['count'].' cheque(s) of '.$data['bank'].' from '.$first);

            return (int) $data['count'];
        });
    }

    public function move(LoanCheque $cheque, string $to, Carbon $date, ?string $note, int $userId): void
    {
        DB::transaction(function () use ($cheque, $to, $date, $note, $userId): void {
            $cheque = LoanCheque::whereKey($cheque->id)->lockForUpdate()->firstOrFail();
            if (! in_array($to, self::STEPS[$cheque->status], true)) {
                throw new \DomainException('This cheque is '.strtolower($cheque->status).', so that cannot be recorded.');
            }
            if ($to === LoanCheque::BANKED && $cheque->dated->gt($date)) {
                throw new \DomainException('The cheque may be banked from '.$cheque->dated->format('d M Y').'.');
            }
            $payment = null;
            if ($to === LoanCheque::CLEARED) {
                $owed = app(RepaymentService::class)->payoffAmount($cheque->loan, $date);
                // The bank already has the money, so what is above the loan waits for the borrower.
                $payment = app(RepaymentService::class)->record($cheque->loan, (float) $cheque->amount, $date, 'Bank', "Cheque {$cheque->cheque_no}, {$cheque->bank}", $userId, allowExcess: (float) $cheque->amount > $owed);
            }
            $cheque->update(['status' => $to, 'note' => $note ?? $cheque->note, ...match ($to) {
                LoanCheque::BANKED => ['banked_on' => $date->toDateString(), 'settled_on' => null],
                LoanCheque::CLEARED => ['settled_on' => $date->toDateString(), 'loan_repayment_id' => $payment->id],
                default => ['settled_on' => $date->toDateString()],
            }]);
            AuditLog::record('CHEQUE', $cheque->loan, $cheque->loan->loan_no, "Cheque {$cheque->cheque_no}: ".strtolower($to).($note ? ', '.$note : ''));
        });
    }
}
