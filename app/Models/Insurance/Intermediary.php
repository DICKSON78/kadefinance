<?php

namespace App\Models\Insurance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An agent, a broker or a bank that brings business for a commission. */
class Intermediary extends Model
{
    public const KINDS = ['Agent', 'Broker', 'Bank'];

    protected $table = 'ins_intermediaries';

    protected $guarded = ['id'];

    protected $casts = [
        'licence_expires_on' => 'date',
        'commission_rate' => 'decimal:4',
        'withholding_rate' => 'decimal:4',
        'is_active' => 'boolean',
    ];

    public function policies(): HasMany
    {
        return $this->hasMany(Policy::class, 'intermediary_id');
    }

    public function licenceExpired(): bool
    {
        return $this->licence_expires_on !== null && $this->licence_expires_on->lt(today());
    }
}
