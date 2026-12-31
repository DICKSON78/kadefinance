<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecurringDepositInstallment extends Model
{
    protected $fillable = [
        'recurring_deposit_id', 'installment_no', 'amount',
        'due_date', 'paid_date', 'status', 'payment_method', 'payer_reference', 'late_fee', 'told_on',
    ];

    protected $casts = [
        'due_date' => 'date',
        'paid_date' => 'date',
        'told_on' => 'date',
    ];

    public function recurringDeposit()
    {
        return $this->belongsTo(RecurringDeposit::class);
    }
}
