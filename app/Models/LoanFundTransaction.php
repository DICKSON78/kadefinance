<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoanFundTransaction extends Model
{
    protected $fillable = [
        'loan_fund_account_id', 'type', 'amount', 'description',
        'transaction_date', 'journal_id', 'created_by',
    ];

    protected $casts = ['transaction_date' => 'date'];

    public function account()
    {
        return $this->belongsTo(\App\Models\LoanFundAccount::class, 'loan_fund_account_id');
    }
}
