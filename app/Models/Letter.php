<?php

namespace App\Models;

use App\Support\SafeHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A letter of the institution. Once signed it does not change any more; it can only be cancelled. */
class Letter extends Model
{
    public const DRAFT = 'Draft';

    public const WAITING = 'Waiting';

    public const SIGNED = 'Signed';

    public const CANCELLED = 'Cancelled';

    public const TONES = [self::DRAFT => 'gray', self::WAITING => 'amber', self::SIGNED => 'green', self::CANCELLED => 'red'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => self::DRAFT, 'is_html' => false];

    protected $casts = ['written_on' => 'date', 'emailed_at' => 'datetime', 'signed_at' => 'datetime', 'is_html' => 'boolean'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signer_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(LetterTemplate::class, 'letter_template_id');
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    /**
     * Letters about clients are open to the staff who see those clients. What is written to others can be
     * private, so only its writer, its signer and those who sign letters see it.
     *
     * @param  Builder<Letter>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->can('letters.sign')) {
            $query->where(fn (Builder $any) => $any->whereNotNull('client_id')->orWhere('created_by', $user->id)->orWhere('signer_id', $user->id));
        }
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::DRAFT, self::WAITING], true);
    }

    public function isSigned(): bool
    {
        return $this->status === self::SIGNED;
    }

    public function receiver(): string
    {
        return (string) ($this->to_name ?: $this->client?->full_name);
    }

    public function email(): ?string
    {
        return $this->to_email ?: $this->client?->email;
    }

    /** The words, safe to show. */
    public function words(): string
    {
        return $this->is_html ? SafeHtml::clean((string) $this->body) : nl2br(e((string) $this->body));
    }

    /** What the signature stands for. A change of any of this, made outside the system too, no longer fits it. */
    public function fingerprint(): string
    {
        return hash_hmac('sha256', (string) json_encode([$this->institution_id, $this->letter_no, $this->written_on->toDateString(), $this->to_name, $this->to_address, $this->copies_to, $this->subject, $this->body, $this->signer_id, $this->signer_name, $this->signer_title, $this->signature_path, $this->stamp_path, $this->signed_at?->toDateTimeString()]), (string) config('app.key'));
    }

    public function isUntouched(): bool
    {
        return $this->seal !== null && hash_equals($this->seal, $this->fingerprint());
    }
}
