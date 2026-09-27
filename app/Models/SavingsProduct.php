<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SavingsProduct extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'code', 'type',
        'interest_rate', 'interest_frequency', 'interest_posting_frequency', 'interest_method',
        'min_balance', 'min_balance_for_interest', 'min_deposit', 'min_withdrawal',
        'max_withdrawal_per_day', 'withdrawal_limit_count', 'lock_in_period_days', 'days_in_year',
        'is_active', 'coa_liability', 'coa_interest_expense', 'coa_cash_account',
        'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = ['is_active' => 'boolean'];

    public function accounts()
    {
        return $this->hasMany(SavingsAccount::class, 'product_id');
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }
}