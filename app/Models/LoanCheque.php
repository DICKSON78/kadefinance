<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A cheque the borrower gave in advance for an installment. */
class LoanCheque extends Model
{
    public const HELD = 'Held';

    public const BANKED = 'Banked';

    public const CLEARED = 'Cleared';

    public const BOUNCED = 'Bounced';

    public const RETURNED = 'Returned';

    protected $guarded = ['id'];

    protected $casts = ['dated' => 'date', 'banked_on' => 'date', 'settled_on' => 'date', 'amount' => 'decimal:2'];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function repayment(): BelongsTo
    {
        return $this->belongsTo(LoanRepayment::class, 'loan_repayment_id')->withoutGlobalScope('not_reversed');
    }
}
