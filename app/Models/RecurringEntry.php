<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A bill or a journal that comes back every month, quarter or year. */
class RecurringEntry extends Model
{
    public const BILL = 'bill';

    public const JOURNAL = 'journal';

    public const EVERY = [1 => 'Every month', 3 => 'Every 3 months', 6 => 'Every 6 months', 12 => 'Every year'];

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true, 'times_done' => 0];

    protected $casts = ['data' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean', 'every_months' => 'integer', 'times_done' => 'integer'];

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** Counted from the first day, so one that starts on the 31st comes back to the 31st after February. */
    public function nextOn(): ?CarbonImmutable
    {
        $next = $this->starts_on->toImmutable()->addMonthsNoOverflow($this->times_done * $this->every_months);

        return $this->ends_on && $next > $this->ends_on ? null : $next;
    }

    public function amount(): float
    {
        return $this->kind === self::BILL ? (float) $this->data['amount'] : (float) collect($this->data['lines'])->sum('debit');
    }
}
