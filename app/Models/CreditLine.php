<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Money a borrower may take in parts, whenever they need it, up to a limit agreed once. */
class CreditLine extends Model
{
    public const WAITING = 'Waiting';

    public const OPEN = 'Open';

    public const REFUSED = 'Refused';

    public const CLOSED = 'Closed';

    protected $guarded = ['id'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'decided_on' => 'date', 'is_revolving' => 'boolean', 'limit_amount' => 'float'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(LoanProduct::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(CreditLineChange::class)->latest('id');
    }

    /** What is taken from the limit: principal still owed and what is promised; on a line used once, everything ever taken. */
    public function used(?Loan $except = null): float
    {
        return round($this->loans->whereIn('status', ['Pending', 'Approved', 'Disbursed', 'Active', 'Paid', 'Written_Off'])->when($except, fn ($loans) => $loans->where('id', '!=', $except->id))->sum(fn (Loan $loan) => match (true) {
            in_array($loan->status, ['Pending', 'Approved'], true) || ! $this->is_revolving => (float) $loan->approved_amount,
            $loan->status === 'Paid' => 0.0,
            // Parts still to be paid out are promised already.
            default => $loan->outstanding_principal + (float) $loan->payouts->whereNull('paid_on')->sum('amount'),
        }), 2);
    }

    public function left(?Loan $except = null): float
    {
        return round(max(0, $this->limit_amount - $this->used($except)), 2);
    }
}
