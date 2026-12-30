<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One round of signatures on a paper. When what it says changes, the round is void and a new one starts. */
class Signing extends Model
{
    public const OPEN = 'Open';

    public const COMPLETE = 'Complete';

    public const VOID = 'Void';

    protected $guarded = ['id'];

    protected $attributes = ['status' => self::OPEN, 'ref' => ''];

    protected $casts = ['completed_at' => 'datetime', 'voided_at' => 'datetime'];

    public function signable(): MorphTo
    {
        return $this->morphTo();
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(Signature::class)->orderBy('step');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /** @return list<array{0: string, 1: ?string}> What each step stands for, and which role signs it. */
    public function plan(): array
    {
        return json_decode($this->steps, true);
    }

    /** @return array<mixed> */
    public function said(): array
    {
        return json_decode($this->content, true);
    }

    public function isComplete(): bool
    {
        return $this->status === self::COMPLETE;
    }

    public function fingerprint(): string
    {
        return hash_hmac('sha256', (string) json_encode([
            $this->id, $this->institution_id, $this->kind, $this->signable_type, $this->signable_id, $this->ref, $this->steps, $this->content, $this->check_code, $this->stamp_path, $this->completed_at?->getTimestamp(),
            $this->signatures->pluck('seal')->all(),
        ]), (string) config('app.key'));
    }

    /** Every signature, and for a finished paper the whole of it, is as it was made. */
    public function isUntouched(): bool
    {
        return $this->signatures->every(fn (Signature $one): bool => hash_equals($one->seal, $one->fingerprint($this)))
            && ($this->completed_at === null || ($this->seal !== null && $this->signatures->count() === count($this->plan()) && hash_equals($this->seal, $this->fingerprint())));
    }

    public function code(): string
    {
        return implode('-', str_split((string) $this->check_code, 4));
    }
}
