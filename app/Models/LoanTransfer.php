<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A running loan, or a part of it, sold to an investor. We go on looking after it. */
class LoanTransfer extends Model
{
    /** Agreed; it changes hands on its day. */
    public const WAITING = 'Waiting';

    public const SOLD = 'Sold';

    /** Sold, and it comes back to us on an agreed day. */
    public const RETURNING = 'Returning';

    public const RETURNED = 'Returned';

    public const CANCELLED = 'Cancelled';

    /** When the day came the loan could no longer be sold. */
    public const FAILED = 'Failed';

    public const NAMES = [
        self::WAITING => ['Agreed', 'amber'], self::SOLD => ['Sold', 'green'], self::RETURNING => ['Coming back', 'blue'],
        self::RETURNED => ['Bought back', 'gray'], self::CANCELLED => ['Called off', 'gray'], self::FAILED => ['Did not go through', 'red'],
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'sells_on' => 'date', 'returns_on' => 'date', 'share_percent' => 'float', 'interest_percent' => 'float', 'fee_percent' => 'float', 'price_percent' => 'float', 'return_price_percent' => 'float',
        'principal' => 'float', 'price' => 'float', 'return_principal' => 'float', 'return_price' => 'float',
    ];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(FundingPartner::class, 'funding_partner_id');
    }

    /** Where in the order of events of the loan it was sold. */
    public function saleAdjustment(): BelongsTo
    {
        return $this->belongsTo(LoanAdjustment::class, 'sale_adjustment_id')->withoutGlobalScopes();
    }

    public function returnAdjustment(): BelongsTo
    {
        return $this->belongsTo(LoanAdjustment::class, 'return_adjustment_id')->withoutGlobalScopes();
    }

    /** What we made on the sale, less what it cost to take it back. Below zero is a loss. */
    public function gain(): float
    {
        return round((float) $this->price - (float) $this->principal + (float) $this->return_principal - (float) $this->return_price, 2);
    }
}
