<?php

namespace App\Models\Insurance;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A standing agreement on what reinsurers take from every policy or claim it covers. */
class Treaty extends Model
{
    public const KINDS = ['Quota share', 'Surplus', 'Excess of loss'];

    protected $table = 'ins_treaties';

    protected $guarded = ['id'];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'ceded_rate' => 'decimal:4',
        'retention' => 'decimal:2',
        'capacity' => 'decimal:2',
        'commission_rate' => 'decimal:4',
        'premium' => 'decimal:2',
    ];

    public function shares(): HasMany
    {
        return $this->hasMany(TreatyShare::class, 'treaty_id');
    }

    public function cessions(): HasMany
    {
        return $this->hasMany(Cession::class, 'treaty_id');
    }

    /** Treaties of one kind that cover a class of business on a date. */
    public function scopeCovering(Builder $query, string $class, string $date): Builder
    {
        return $query->where(fn (Builder $any) => $any->whereNull('class')->orWhere('class', $class))
            ->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date);
    }
}
