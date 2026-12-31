<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What was known about a loan and its borrower at the moment it was approved or refused. It is never changed. */
class LoanDecision extends Model
{
    public const APPROVED = 'Approved';

    public const REFUSED = 'Refused';

    protected $guarded = ['id'];

    protected $casts = ['amount' => 'float', 'decided_at' => 'datetime'];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /** @return array{groups: array<string, list<array{0: string, 1: string}>>, rules: list<array<string, string>>, score: array<string, mixed>, warnings: list<string>} */
    public function content(): array
    {
        return json_decode($this->facts, true);
    }

    /** A change made later, outside the system too, no longer fits the seal. */
    public function fingerprint(): string
    {
        return hash_hmac('sha256', (string) json_encode([$this->loan_id, $this->outcome, number_format($this->amount, 2, '.', ''), $this->decided_by_name, $this->decided_as, $this->note, $this->facts, $this->decided_at->toDateTimeString()]), (string) config('app.key'));
    }

    public function isUntouched(): bool
    {
        return hash_equals($this->seal, $this->fingerprint());
    }
}
