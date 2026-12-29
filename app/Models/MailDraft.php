<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A message somebody began to write, or one that waits for its time. Only its writer sees it. */
class MailDraft extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['recipients' => 'array', 'cc' => 'array', 'bcc' => 'array', 'is_together' => 'boolean', 'send_at' => 'datetime', 'sending_at' => 'datetime'];

    /** @return HasMany<MailFile, $this> */
    public function attached(): HasMany
    {
        return $this->hasMany(MailFile::class);
    }

    /** @return BelongsTo<User, $this> */
    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** What the writing window needs to go on. @return array<string, mixed> */
    public function forWindow(): array
    {
        return [
            'id' => $this->id, 'channel' => $this->channel, 'to' => $this->recipients ?? [], 'cc' => $this->cc ?? [], 'bcc' => $this->bcc ?? [], 'subject' => (string) $this->subject, 'body' => (string) $this->body, 'html' => $this->html,
            'together' => $this->is_together, 'answer' => $this->answer_to, 'label' => $this->mail_label_id, 'sendAt' => $this->send_at?->format('Y-m-d\TH:i'), 'files' => $this->attached->where('is_inline', false)->map->forWindow()->values()->all(),
        ];
    }
}
