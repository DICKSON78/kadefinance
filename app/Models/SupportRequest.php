<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** What an institution asked of the platform, and what was answered. */
class SupportRequest extends Model
{
    /** The platform has to do something. */
    public const WAITING = 'Waiting';

    /** The institution has to read, answer or pay. */
    public const ANSWERED = 'Answered';

    public const CLOSED = 'Closed';

    public const BRANCHES = 'branches';

    /** Begun in the corner of the support page; both sides follow it while it goes on. */
    public const CHAT = 'chat';

    /** @var array<string, array{string, string}> What it can be about: icon and name. */
    public const KINDS = [
        'help' => ['ph-lifebuoy', 'Something does not work'],
        'question' => ['ph-question', 'How do I do this'],
        'billing' => ['ph-receipt', 'Plan and payment'],
        'idea' => ['ph-lightbulb', 'Something we miss'],
        self::BRANCHES => ['ph-buildings', 'More branches'],
        self::CHAT => ['ph-chats-circle', 'Live chat'],
    ];

    protected $guarded = ['id'];

    protected $casts = ['closed_at' => 'datetime', 'branches_asked' => 'integer', 'branches_given' => 'integer'];

    /** @return HasMany<SupportMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class);
    }

    /** @return HasOne<SupportMessage, $this> */
    public function lastMessage(): HasOne
    {
        return $this->hasOne(SupportMessage::class)->latestOfMany();
    }

    /** @return BelongsTo<Institution, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<BillingInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }

    /** @param  Builder<SupportRequest>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', '!=', self::CLOSED);
    }

    public function isOpen(): bool
    {
        return $this->status !== self::CLOSED;
    }

    /** Somebody sees their own; whoever runs the settings sees all of the institution. @param  Builder<SupportRequest>  $query */
    public function scopeSeenBy(Builder $query, User $user): void
    {
        $query->when(! $user->can('settings.manage'), fn (Builder $own) => $own->where('created_by', $user->id));
    }

    public function tone(): string
    {
        return match ($this->status) {
            self::WAITING => 'amber', self::ANSWERED => 'blue', default => 'green',
        };
    }
}
