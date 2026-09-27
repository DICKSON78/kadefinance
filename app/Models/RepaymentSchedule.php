<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RepaymentSchedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'loan_id', 'installment_no', 'due_date', 'start_date',
        'principal', 'interest', 'fees', 'penalty', 'total',
        'paid_principal', 'paid_interest', 'paid_fees', 'paid_penalty',
        'paid_total', 'balance', 'status', 'paid_at',
    ];

    protected $casts = [
        'due_date' => 'date',
        'start_date' => 'date',
        'paid_at' => 'datetime',
    ];

    public function loan()
    {
        return $this->belongsTo(Loan::class);
    }

    public function isFullyPaid(): bool
    {
        return $this->paid_total >= $this->total;
    }
}