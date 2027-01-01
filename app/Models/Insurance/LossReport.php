<?php

namespace App\Models\Insurance;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A loss a customer wrote down on their own page. It becomes a claim only when the company registers it. */
class LossReport extends Model
{
    public const NEW = 'New';

    public const REGISTERED = 'Registered';

    public const CLOSED = 'Closed';

    protected $table = 'ins_loss_reports';

    protected $guarded = ['id'];

    protected $casts = ['loss_on' => 'date', 'estimate' => 'decimal:2', 'answered_at' => 'datetime'];

    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PolicyItem::class);
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    public function tone(): string
    {
        return match ($this->status) {
            self::NEW => 'amber',
            self::REGISTERED => 'green',
            default => 'gray',
        };
    }
}
