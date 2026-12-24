<?php

namespace App\Models\Insurance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A company that takes part of the risk, and pays its part of the claims. */
class Reinsurer extends Model
{
    protected $table = 'ins_reinsurers';

    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function cessions(): HasMany
    {
        return $this->hasMany(Cession::class, 'reinsurer_id');
    }
}
