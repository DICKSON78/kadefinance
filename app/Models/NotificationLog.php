<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationLog extends Model
{
    protected $fillable = [
        'institution_id', 'channel', 'recipient', 'subject', 'content',
        'status', 'error', 'related_type', 'related_id', 'sent_at', 'files', 'created_by',
        'direction', 'html', 'people', 'from_name', 'from_email', 'message_id', 'thread_id', 'imap_uid', 'read_at', 'archived_at', 'mail_label_id',
        'gateway', 'gateway_ref', 'delivery', 'delivery_note', 'delivered_at',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'files' => 'array',
        'people' => 'array',
        'read_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    public function author()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<MailFile, $this> */
    public function attached(): HasMany
    {
        return $this->hasMany(MailFile::class);
    }

    /** @return BelongsTo<MailLabel, $this> */
    public function label(): BelongsTo
    {
        return $this->belongsTo(MailLabel::class, 'mail_label_id');
    }

    /** @return Collection<int, NotificationLog> The other messages of the same conversation, the oldest first. */
    public function conversation(): Collection
    {
        $first = $this->thread_id ?? $this->id;

        return self::where('institution_id', $this->institution_id)->whereKeyNot($this->id)->where(fn ($any) => $any->whereKey($first)->orWhere('thread_id', $first))->orderBy('sent_at')->limit(50)->get();
    }

    public function isIncoming(): bool
    {
        return $this->direction === 'in';
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }
}
