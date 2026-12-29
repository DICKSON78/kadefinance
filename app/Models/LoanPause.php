<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** A time in which a borrower has nothing to pay. The installments that would fall due move on by that time. */
class LoanPause extends Model
{
    public const FREE = 'free';

    public const CHARGED = 'charged';

    public const UNITS = ['days', 'weeks', 'months'];

    protected $guarded = ['id'];

    protected $casts = ['starts_on' => 'date', 'state_before' => 'array', 'distress' => 'boolean', 'cancelled_at' => 'datetime', 'interest_added' => 'decimal:2'];

    /** @param  Builder<self>  $query */
    public function scopeStanding(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('cancelled_at'));
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function move(Carbon $date): Carbon
    {
        return match ($this->unit) {
            'days' => $date->copy()->addDays($this->length),
            'weeks' => $date->copy()->addWeeks($this->length),
            default => $date->copy()->addMonthsNoOverflow($this->length),
        };
    }

    public function endsOn(): Carbon
    {
        return $this->move($this->starts_on);
    }

    public function describe(): string
    {
        return $this->length.' '.Str::plural(Str::singular($this->unit), $this->length).' from '.$this->starts_on->format('d M Y');
    }
}
