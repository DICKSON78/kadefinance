<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Submitted, then Approved or Rejected; an approved claim becomes Paid once it settles the loan. */
class InsuranceClaim extends Model
{
    public const EVENTS = ['Death', 'Permanent disability', 'Critical illness', 'Loss of business', 'Fire', 'Theft', 'Other'];

    protected $fillable = [
        'institution_id', 'claim_no', 'loan_id', 'insurer_id', 'event', 'event_date', 'details',
        'amount_claimed', 'amount_paid', 'status', 'decision_note', 'decided_on', 'paid_on', 'repayment_id', 'created_by',
    ];

    protected $casts = ['event_date' => 'date', 'decided_on' => 'date', 'paid_on' => 'date'];

    /** @return BelongsTo<Loan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /** @return BelongsTo<Insurer, $this> */
    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Insurer::class);
    }
}
