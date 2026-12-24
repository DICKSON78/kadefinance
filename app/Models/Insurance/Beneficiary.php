<?php

namespace App\Models\Insurance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who is paid when the insured person dies. */
class Beneficiary extends Model
{
    protected $table = 'ins_beneficiaries';

    protected $guarded = ['id'];

    protected $casts = [
        'share' => 'decimal:4',
    ];

    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class);
    }
}
