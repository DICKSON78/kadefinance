<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

class VicobaMember extends Pivot
{
    use HasFactory;

    public $incrementing = true;

    protected $table = 'group_members';

    protected $casts = [
        'joined_at' => 'date',
        'left_at' => 'date',
        'share_capital' => 'decimal:2',
        'social_fund' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    /** Money or meetings are tied to this membership; deleting it would delete them too. */
    public function hasHistory(): bool
    {
        return $this->share_capital > 0 || $this->social_fund > 0
            || $this->loans()->exists() || $this->loanRepayments()->exists() || $this->meetingItems()->exists();
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function group()
    {
        return $this->belongsTo(Group::class, 'group_id');
    }

    public function loans()
    {
        return $this->hasMany(VicobaLoan::class, 'member_id');
    }

    /** @return HasMany<VicobaFine, $this> */
    public function fines(): HasMany
    {
        return $this->hasMany(VicobaFine::class, 'member_id');
    }

    public function getNameAttribute(): string
    {
        return $this->client?->full_name ?? 'Member';
    }

    public function loanRepayments()
    {
        return $this->hasMany(VicobaLoanRepayment::class, 'member_id');
    }

    public function meetingItemFor($meetingId)
    {
        return $this->hasOne(VicobaMeetingItem::class, 'member_id')->where('meeting_id', $meetingId);
    }

    public function meetingItems()
    {
        return $this->hasMany(VicobaMeetingItem::class, 'member_id');
    }

    public function getDisbursedAttribute()
    {
        return $this->meetingItems()->sum('loan_disbursed');
    }

    public function getRepaidAttribute()
    {
        return $this->meetingItems()->sum('loan_repayment');
    }

    /**
     * Interest paid on earlier loans is part of what was repaid, so the open loans decide what is still owed.
     */
    public function getLoanBalanceAttribute()
    {
        return $this->loans()->exists()
            ? (float) $this->loans()->where('status', 'Open')->sum('balance')
            : max(0, $this->disbursed - $this->repaid);
    }

    public function getShareValueAttribute()
    {
        $config = $this->group?->vicoba_config ?? [];

        return $config['share_value'] ?? 1000;
    }
}
