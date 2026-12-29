<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecurringDepositInstallment extends Model
{
    protected $fillable = [
        'recurring_deposit_id', 'installment_no', 'amount',
        'due_date', 'paid_date', 'status', 'payment_method',
    ];

    protected $casts = [
        'due_date' => 'date',
        'paid_date' => 'date',
    ];

    public function recurringDeposit()
    {
        return $this->belongsTo(RecurringDeposit::class);
    }
}
