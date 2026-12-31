<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One sending of loan money through a payment gateway. */
class GatewayPayout extends Model
{
    /** In our books, and the gateway has not said yet that it has the order. */
    public const WAITING = 'Waiting';

    public const ON_THE_WAY = 'On_The_Way';

    public const ARRIVED = 'Arrived';

    public const FAILED = 'Failed';

    public const STATUSES = [self::WAITING => ['Being sent', 'amber'], self::ON_THE_WAY => ['On the way', 'blue'], self::ARRIVED => ['Arrived', 'green'], self::FAILED => ['Not sent', 'red']];

    protected $guarded = ['id'];

    protected $casts = ['amount' => 'float', 'fee' => 'float', 'settled_at' => 'datetime'];

    /** @return BelongsTo<Loan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /** @return BelongsTo<MoneySending, $this> */
    public function sending(): BelongsTo
    {
        return $this->belongsTo(MoneySending::class, 'money_sending_id');
    }

    /** @return BelongsTo<LoanAdjustment, $this> */
    public function part(): BelongsTo
    {
        return $this->belongsTo(LoanAdjustment::class, 'loan_adjustment_id');
    }

    public function isOver(): bool
    {
        return in_array($this->status, [self::ARRIVED, self::FAILED], true);
    }
}
