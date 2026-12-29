<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something a member of staff promised to do, for a client, for a lead, or for neither. */
class CrmTask extends Model
{
    public const KINDS = ['Call' => 'ph-phone', 'Visit' => 'ph-map-pin', 'Meeting' => 'ph-users', 'Message' => 'ph-chat-text', 'Other' => 'ph-check-square'];

    protected $guarded = ['id'];

    protected $casts = ['due_on' => 'date', 'done_at' => 'datetime'];

    /** @param  Builder<self>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('done_at');
    }

    public function isLate(): bool
    {
        return ! $this->done_at && $this->due_on->lt(today());
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function officer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
