<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\Originator;
use App\Models\OriginatorPayment;
use Illuminate\Support\Facades\DB;

/** Commission of those who bring borrowers: owed from the day a loan is paid out, gone again when the payout is taken back. */
class Originators
{
    public function __construct(private readonly JournalPoster $journals) {}

    public function earn(Loan $loan): void
    {
        $commission = $loan->originator ? round((float) $loan->approved_amount * $loan->originator->commission_pct / 100) : 0.0;
        $loan->update(['originator_commission' => $commission]);
        if ($commission > 0) {
            $this->journals->post($this->journals->originatorCommission($loan), again: $this->journals->isUndone('originator_commission', $loan->id));
        }
    }

    public function takeBack(Loan $loan, string $reason, int $userId): void
    {
        $this->journals->undo('originator_commission', $loan->id, $reason, $userId);
        $loan->update(['originator_commission' => 0]);
    }

    /** @param  array{amount: float|string, paid_on: string, payment_method: string, reference?: string|null}  $data */
    public function pay(Originator $originator, array $data, int $userId): OriginatorPayment
    {
        return DB::transaction(function () use ($originator, $data, $userId): OriginatorPayment {
            $originator = Originator::whereKey($originator->id)->lockForUpdate()->firstOrFail();
            if ((float) $data['amount'] > $owed = max(0, $originator->owed())) {
                throw new \DomainException('Only TZS '.number_format($owed).' is owed to '.$originator->name.'.');
            }
            $payment = $originator->payments()->create($data + ['institution_id' => $originator->institution_id, 'created_by' => $userId]);
            $this->journals->post($this->journals->originatorPayment($payment->setRelation('originator', $originator)));
            AuditLog::record('PAY', $originator, $originator->name, 'Commission of TZS '.number_format((float) $payment->amount).' paid');

            return $payment;
        });
    }

    public function reverse(OriginatorPayment $payment, string $reason, int $userId): void
    {
        DB::transaction(function () use ($payment, $reason, $userId): void {
            $payment = OriginatorPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->reversed_at) {
                throw new \DomainException('This has already been reversed.');
            }
            $payment->update(['reversed_at' => now(), 'reversal_reason' => $reason]);
            $this->journals->undo('originator_payment', $payment->id, $reason, $userId);
            AuditLog::record('REVERSE', $payment->originator, $payment->originator->name, 'Commission of TZS '.number_format((float) $payment->amount).' reversed: '.$reason);
        });
    }
}
