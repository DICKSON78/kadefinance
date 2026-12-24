<?php

namespace App\Models\Insurance;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money settled with an intermediary, a reinsurer or the tax authority. */
class Settlement extends Model
{
    protected $table = 'ins_settlements';

    protected $guarded = ['id'];

    protected $casts = [
        'settled_on' => 'date',
        'amount' => 'decimal:2',
        'withholding' => 'decimal:2',
    ];

    public function intermediary(): BelongsTo
    {
        return $this->belongsTo(Intermediary::class);
    }

    public function reinsurer(): BelongsTo
    {
        return $this->belongsTo(Reinsurer::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
