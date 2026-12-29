<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A yearly rate that loans can follow. Its value changes on set days; loans add their own margin. */
class BaseRate extends Model
{
    protected $guarded = ['id'];

    /** @return HasMany<BaseRateValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(BaseRateValue::class)->orderByDesc('starts_on');
    }

    public function valueOn(\DateTimeInterface $date): ?BaseRateValue
    {
        return $this->values()->whereDate('starts_on', '<=', $date)->first();
    }

    /** The rate of a loan or product that follows this one, in the time unit that it uses itself. */
    public function rateFor(\DateTimeInterface $date, float $margin, ?string $frequency): ?float
    {
        $value = $this->valueOn($date);

        return $value ? round(max(0, (float) $value->rate + $margin) / ($frequency === 'annually' ? 1 : 12), 4) : null;
    }
}
