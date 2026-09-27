<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LoanProduct extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'code', 'description',
        'interest_method', 'amortization_type', 'repayment_strategy',
        'interest_rate', 'rate_frequency', 'repayment_frequency',
        'min_amount', 'max_amount', 'min_duration', 'max_duration', 'duration_unit',
        'processing_fee_pct', 'insurance_pct',
        'penalty_rate', 'penalty_type',
        'grace_period_principal', 'grace_period_interest',
        'requires_collateral', 'requires_guarantors',
        'coa_loan_receivable', 'coa_interest_income', 'coa_fee_income',
        'coa_penalty_income', 'coa_cash_account',
        'is_active', 'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = [
        'requires_collateral' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function loans()
    {
        return $this->hasMany(Loan::class, 'product_id');
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }
}