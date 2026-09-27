<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RecurringDeposit extends Model
{
    use HasFactory;

    protected $fillable = [
        'deposit_no', 'client_id', 'product_id', 'installment_amount', 'interest_rate',
        'installment_frequency', 'total_installments', 'paid_installments', 'balance',
        'start_date', 'maturity_date', 'status', 'closed_date',
        'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'maturity_date' => 'date',
        'closed_date' => 'date',
    ];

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