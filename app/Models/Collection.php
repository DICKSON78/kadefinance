<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;

/** One contact with a borrower about late installments, with what they promised. */
class Collection extends Model
{
    public const WAYS = ['Call', 'Visit', 'SMS', 'WhatsApp', 'Email', 'Letter', 'Meeting', 'Legal notice'];

    public const OUTCOMES = ['Answered', 'No answer', 'Promised to pay', 'Paid', 'Refused', 'Disputes the amount', 'Number not reachable', 'Asks for help'];

    protected $fillable = [
        'collection_case_id', 'outcome',
        'institution_id', 'loan_id', 'client_id', 'days_overdue', 'aging_bucket', 'total_overdue',
        'collection_officer_id', 'strategy', 'last_action_date', 'last_action_note',
        'promise_date', 'promise_amount', 'promise_kept', 'status',
    ];

    protected $casts = [
        'last_action_date' => 'datetime',
        'promise_date' => 'date',
    ];

    /**
     * Whether the money promised came: `kept`, `broken`, `waiting`, or null without a promise.
     *
     * @param  SupportCollection<int, LoanRepayment>  $repayments  Payments on the same loan.
     */
    public function promiseState(SupportCollection $repayments): ?string
    {
        if (! $this->promise_date) {
            return null;
        }

        $paid = $repayments->filter(fn (LoanRepayment $repayment) => $repayment->created_at->gte($this->last_action_date)
            && $repayment->payment_date->lte($this->promise_date))->sum('amount');

        return match (true) {
            $paid >= $this->promise_amount => 'kept',
            $this->promise_date->lt(today()) => 'broken',
            default => 'waiting',
        };
    }

    public function case()
    {
        return $this->belongsTo(CollectionCase::class, 'collection_case_id');
    }

    public function officer()
    {
        return $this->belongsTo(User::class, 'collection_officer_id');
    }

    public function loan()
    {
        return $this->belongsTo(Loan::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}
