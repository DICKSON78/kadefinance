<?php

namespace App\Models\Concerns;

use App\Models\District;
use App\Models\Region;
use App\Models\Street;
use App\Models\Ward;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Region, district, ward and street of a client, a branch or an institution. */
trait HasLocation
{
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }

    public function street(): BelongsTo
    {
        return $this->belongsTo(Street::class);
    }

    /** From the street up to the region, or null when nothing was recorded. */
    public function getLocationAttribute(): ?string
    {
        return implode(', ', array_filter([$this->street?->name, $this->ward?->name, $this->district?->name, $this->region?->name])) ?: null;
    }
}
