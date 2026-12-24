<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SavingsTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'savings_account_id', 'type', 'amount', 'balance_before', 'balance_after',
        'reference', 'description', 'payment_method', 'journal_id', 'created_by',
    ];

    /** Whether the movement added to the balance. */
    public function isCredit(): bool
    {
        return in_array($this->type, ['Deposit', 'Interest', 'Transfer_In'], true);
    }

    public function account()
    {
        return $this->belongsTo(SavingsAccount::class, 'savings_account_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
