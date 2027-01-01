<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Collection;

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

    /** Money, fines, posts or meetings are tied to this membership; deleting it would delete them too. */
    public function hasHistory(): bool
    {
        $of = fn (string $model, string $column = 'member_id') => $model::where('group_id', $this->group_id)->where($column, $this->id)->exists();

        return $this->share_capital > 0 || $this->social_fund > 0 || $this->meetingItems()->exists()
            || collect([VicobaLoan::class, VicobaLoanRepayment::class, VicobaFine::class, VicobaLoanRequest::class, VicobaTerm::class, VicobaAttendance::class, VicobaFundLedger::class, VicobaShareMove::class])->contains(fn (string $model) => $of($model))
            || $of(VicobaShareMove::class, 'to_member_id') || VicobaCertificate::where('member_id', $this->id)->exists()
            || VicobaLoan::where('group_id', $this->group_id)->whereJsonContains('guarantors', $this->id)->exists() || VicobaLoanRequest::where('group_id', $this->group_id)->whereJsonContains('guarantors', $this->id)->exists();
    }

    /** @return Collection<int, int> Ids of the members who cannot be deleted, found at once for the whole group. */
    public static function withHistory(Group $group): Collection
    {
        $members = self::where('group_id', $group->id);
        $ids = (clone $members)->where(fn ($query) => $query->where('share_capital', '>', 0)->orWhere('social_fund', '>', 0))->pluck('id');
        foreach ([VicobaLoan::class, VicobaLoanRepayment::class, VicobaFine::class, VicobaLoanRequest::class, VicobaTerm::class, VicobaAttendance::class, VicobaFundLedger::class, VicobaShareMove::class] as $model) {
            $ids = $ids->merge($model::where('group_id', $group->id)->whereNotNull('member_id')->distinct()->pluck('member_id'));
        }

        return $ids->merge(VicobaShareMove::where('group_id', $group->id)->whereNotNull('to_member_id')->pluck('to_member_id'))
            ->merge(VicobaMeetingItem::whereIn('member_id', (clone $members)->select('id'))->distinct()->pluck('member_id'))->merge(VicobaCertificate::whereIn('member_id', (clone $members)->select('id'))->pluck('member_id'))
            ->merge(VicobaLoan::where('group_id', $group->id)->pluck('guarantors')->flatten())->merge(VicobaLoanRequest::where('group_id', $group->id)->pluck('guarantors')->flatten())
            ->filter()->map(fn ($id) => (int) $id)->unique()->values();
    }

    /** What keeps this person in the group: what they hold, owe or guaranteed. */
    public function ties(): ?string
    {
        $behind = VicobaLoan::where('group_id', $this->group_id)->where('status', 'Open')->whereJsonContains('guarantors', $this->id)->count();

        return collect([
            (float) $this->share_capital > 0 ? 'holds shares of TZS '.number_format((float) $this->share_capital) : null,
            $this->loans()->where('status', 'Open')->exists() ? 'owes TZS '.number_format((float) $this->loans()->where('status', 'Open')->sum('balance')) : null,
            $this->fines()->where('status', 'Open')->exists() ? 'has fines not paid' : null,
            $behind > 0 ? 'guaranteed '.$behind.' open loan(s)' : null,
        ])->filter()->join(', ', ' and ') ?: null;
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

    /** @return HasMany<VicobaTerm, $this> */
    public function terms(): HasMany
    {
        return $this->hasMany(VicobaTerm::class, 'member_id');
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
