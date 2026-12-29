<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A fine a member was given, and how much of it is paid. */
class VicobaFine extends Model
{
    protected $fillable = ['institution_id', 'group_id', 'member_id', 'meeting_id', 'reason', 'amount', 'paid', 'status', 'fined_on', 'note', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'paid' => 'decimal:2', 'fined_on' => 'date'];

    public function owed(): float
    {
        return $this->status === 'Open' ? round((float) $this->amount - (float) $this->paid, 2) : 0.0;
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id');
    }

    /** @return BelongsTo<VicobaMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(VicobaMember::class, 'member_id');
    }

    /** @return BelongsTo<VicobaMeeting, $this> */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(VicobaMeeting::class, 'meeting_id');
    }

    /** @return HasMany<VicobaFinePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(VicobaFinePayment::class, 'fine_id');
    }
}
