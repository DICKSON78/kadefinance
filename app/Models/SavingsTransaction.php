<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SavingsTransaction extends Model
{
    use HasFactory;

    /** What the client did, as against interest or charges the institution added. */
    public const BY_CLIENT = ['Deposit', 'Withdrawal', 'Transfer_In', 'Transfer_Out', 'Loan_Payment', 'To_Deposit', 'Unclaimed_Return', 'To_Shares'];

    public const NAMES = [
        'Tax' => 'Tax on interest', 'Overdraft_Interest' => 'Overdraft interest', 'To_Deposit' => 'To a deposit', 'From_Deposit' => 'From a deposit', 'To_Shares' => 'Shares bought', 'From_Shares' => 'Shares given back',
        'Unclaimed' => 'Moved to unclaimed money', 'Unclaimed_Return' => 'Back from unclaimed money',
    ];

    protected $fillable = [
        'savings_account_id', 'type', 'amount', 'balance_before', 'balance_after',
        'reference', 'description', 'payment_method', 'journal_id', 'created_by',
        'center_meeting_id', 'reversed_at', 'reversed_by', 'reversal_reason',
    ];

    protected $casts = ['reversed_at' => 'datetime'];

    /** Whether the movement added to the balance. */
    public function isCredit(): bool
    {
        return in_array($this->type, ['Deposit', 'Interest', 'Transfer_In', 'Loan_Payment_Return', 'Withdrawal_Reversal', 'Opening', 'Loan_Refund', 'From_Deposit', 'Unclaimed_Return', 'From_Shares', 'Dividend'], true);
    }

    public function name(): string
    {
        return self::NAMES[$this->type] ?? str_replace('_', ' ', $this->type);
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
