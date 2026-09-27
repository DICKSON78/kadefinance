<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoanFundAccount extends Model
{
    protected $fillable = [
        'account_no', 'name', 'balance', 'source', 'description',
        'status', 'institution_id', 'branch_id', 'created_by',
    ];

    public function transactions()
    {
        return $this->hasMany(\App\Models\LoanFundTransaction::class, 'loan_fund_account_id');
    }

    public function institution()
    {
        return $this->belongsTo(\App\Models\Institution::class);
    }
}
