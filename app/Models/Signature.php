<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One signature on a paper, as the name, title and picture were on that day. */
class Signature extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['step' => 'integer', 'signed_at' => 'datetime'];

    public function signing(): BelongsTo
    {
        return $this->belongsTo(Signing::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fingerprint(Signing $signing): string
    {
        return hash_hmac('sha256', (string) json_encode([
            $signing->id, $signing->institution_id, $signing->kind, $signing->content, $this->step, $this->user_id, $this->name, $this->title, $this->signature_path, $this->note, $this->signed_at->getTimestamp(),
        ]), (string) config('app.key'));
    }
}
