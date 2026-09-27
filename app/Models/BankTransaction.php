<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankTransaction extends Model
{
    protected $fillable = [
        'bank_account_id', 'type', 'amount', 'description',
        'transaction_date', 'journal_id', 'created_by',
    ];

    protected $casts = ['transaction_date' => 'date'];

    public function account()
    {
        return $this->belongsTo(\App\Models\BankAccount::class);
    }
}
