<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A change to a running loan that is neither a payment nor a pause. */
class LoanAdjustment extends Model
{
    /** Interest, fees or late charges the borrower no longer has to pay. */
    public const WAIVER = 'waiver';

    /** What is late is shared over the installments still to come. */
    public const SPREAD = 'spread';

    /** What is late moves to new installments after the last one. */
    public const EXTEND = 'extend';

    /** Another part of a loan that is paid out in parts. */
    public const PAYOUT = 'payout';

    /** The bank or mobile operator took a payment back. */
    public const CHARGEBACK = 'chargeback';

    /** Principal that was missing on the loan. */
    public const CORRECTION = 'correction';

    /** The base rate that the loan follows has changed. */
    public const RATE = 'rate';

    /** Sold to an investor; nothing changes for the borrower. */
    public const SOLD = 'sold';

    public const BOUGHT_BACK = 'bought_back';

    /** A new exchange rate on a loan in another currency. It follows the rates, so nobody takes it back by hand. */
    public const RESTATE = 'restate';

    /** Others are part of what happened too, and cannot be taken back alone. */
    public const OWNER_CHANGES = [self::SOLD, self::BOUGHT_BACK];

    public const BY_ITSELF = [...self::OWNER_CHANGES, self::RESTATE];

    public const NAMES = [
        self::RESTATE => 'New exchange rate',
        self::SOLD => 'Sold', self::BOUGHT_BACK => 'Bought back',
        self::RATE => 'New interest rate',
        self::WAIVER => 'Waived', self::SPREAD => 'Late amounts shared out', self::EXTEND => 'Late amounts moved to the end',
        self::PAYOUT => 'Paid out', self::CHARGEBACK => 'Payment taken back', self::CORRECTION => 'Principal added',
    ];

    protected $guarded = ['id'];

    protected $casts = ['happened_on' => 'date', 'state_before' => 'array', 'distress' => 'boolean', 'cancelled_at' => 'datetime', 'amount' => 'decimal:2', 'rate' => 'decimal:4', 'principal_change' => 'decimal:2'];

    /** @param  Builder<self>  $query */
    public function scopeStanding(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('cancelled_at'));
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function repayment(): BelongsTo
    {
        return $this->belongsTo(LoanRepayment::class, 'loan_repayment_id')->withoutGlobalScope('not_reversed');
    }

    public function describe(): string
    {
        return self::NAMES[$this->kind].($this->part ? ' '.['interest' => 'interest', 'fees' => 'fees', 'penalty' => 'late charges'][$this->part] : '')
            .($this->rate !== null ? ', '.(float) $this->rate.'%' : '')
            .($this->fx_rate !== null ? ', 1 '.$this->loan?->currency.' = TZS '.number_format((float) $this->fx_rate, 2) : '')
            .((float) $this->amount > 0 ? ', TZS '.number_format((float) $this->amount) : '');
    }
}
