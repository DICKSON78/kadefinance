<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SavingsTransaction extends Model
{
    use HasFactory;

    /** What the client did, as against interest or charges the institution added. */
    public const BY_CLIENT = ['Deposit', 'Withdrawal', 'Transfer_In', 'Transfer_Out', 'Loan_Payment', 'To_Deposit', 'Unclaimed_Return', 'To_Shares'];

    public const NAMES = [
        'Tax' => 'Tax on interest', 'Overdraft_Interest' => 'Overdraft interest', 'To_Deposit' => 'To a deposit', 'From_Deposit' => 'From a deposit', 'To_Shares' => 'Shares bought', 'From_Shares' => 'Shares given back',
        'Charge_Return' => 'Charge given back', 'Interest_Return' => 'Interest taken back', 'Tax_Return' => 'Tax given back', 'Overdraft_Interest_Return' => 'Overdraft interest given back',
        'Interest_Correction' => 'Interest put right', 'Tax_Correction' => 'Tax put right',
        'Unclaimed' => 'Moved to unclaimed money', 'Unclaimed_Return' => 'Back from unclaimed money',
    ];

    /** They undo another movement. Interest is counted as if neither of the two had been. */
    public const UNDOING = ['Deposit_Reversal', 'Withdrawal_Reversal', 'Loan_Payment_Return', 'Loan_Refund_Return', 'Charge_Return', 'Interest_Return', 'Tax_Return', 'Overdraft_Interest_Return'];

    protected $fillable = [
        'savings_account_id', 'type', 'amount', 'balance_before', 'balance_after',
        'reference', 'description', 'payment_method', 'journal_id', 'created_by',
        'center_meeting_id', 'reversed_at', 'reversed_by', 'reversal_reason',
        'payer_reference', 'interest_posting_id', 'signed_by',
    ];

    protected $casts = ['reversed_at' => 'datetime', 'signed_by' => 'array'];

    /** Whether the movement added to the balance. */
    public function isCredit(): bool
    {
        return in_array($this->type, ['Deposit', 'Interest', 'Transfer_In', 'Loan_Payment_Return', 'Withdrawal_Reversal', 'Opening', 'Loan_Refund', 'From_Deposit', 'Unclaimed_Return', 'From_Shares', 'Dividend', 'Charge_Return', 'Tax_Return', 'Overdraft_Interest_Return', 'Tax_Correction'], true);
    }

    public function name(): string
    {
        return self::NAMES[$this->type] ?? str_replace('_', ' ', $this->type);
    }

    public function account()
    {
        return $this->belongsTo(SavingsAccount::class, 'savings_account_id');
    }

    /** @return HasMany<ChargeApplication, $this> What this withdrawal cost. */
    public function charges(): HasMany
    {
        return $this->hasMany(ChargeApplication::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
