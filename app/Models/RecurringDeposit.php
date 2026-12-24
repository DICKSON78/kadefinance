<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RecurringDeposit extends Model
{
    use HasFactory;

    protected $fillable = [
        'deposit_no', 'client_id', 'product_id', 'installment_amount', 'interest_rate',
        'installment_frequency', 'total_installments', 'paid_installments', 'balance',
        'start_date', 'maturity_date', 'status', 'closed_date', 'interest_paid',
        'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'maturity_date' => 'date',
        'closed_date' => 'date',
    ];

    /** Simple interest on each contribution from the day it was paid, up to maturity. */
    public function interestEarnedBy(Carbon $date): float
    {
        $end = $date->copy()->startOfDay()->min($this->maturity_date);

        return round($this->installments->whereNotNull('paid_date')->sum(
            fn (RecurringDepositInstallment $installment) => $installment->amount * $this->interest_rate / 100
                * max(0, (int) $installment->paid_date->diffInDays($end, false)) / 365
        ));
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function product()
    {
        return $this->belongsTo(SavingsProduct::class, 'product_id');
    }

    public function installments()
    {
        return $this->hasMany(RecurringDepositInstallment::class);
    }
}
