<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SavingsTransaction extends Model
{
    use HasFactory;

    /** What the client did, as against interest or charges the institution added. */
    public const BY_CLIENT = ['Deposit', 'Withdrawal', 'Transfer_In', 'Transfer_Out', 'Loan_Payment'];

    protected $fillable = [
        'savings_account_id', 'type', 'amount', 'balance_before', 'balance_after',
        'reference', 'description', 'payment_method', 'journal_id', 'created_by',
        'center_meeting_id', 'reversed_at', 'reversed_by', 'reversal_reason',
    ];

    protected $casts = ['reversed_at' => 'datetime'];

    /** Whether the movement added to the balance. */
    public function isCredit(): bool
    {
        return in_array($this->type, ['Deposit', 'Interest', 'Transfer_In', 'Loan_Payment_Return', 'Withdrawal_Reversal', 'Opening'], true);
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
