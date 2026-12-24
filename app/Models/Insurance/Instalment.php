<?php

namespace App\Models\Insurance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Premium that falls due on a date. */
class Instalment extends Model
{
    protected $table = 'ins_instalments';

    protected $guarded = ['id'];

    protected $casts = [
        'due_on' => 'date',
        'amount' => 'decimal:2',
    ];

    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class);
    }
}
