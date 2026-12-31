<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The borrower's answer to the terms of an approved loan, given on the client page. It is never changed. */
class LoanOffer extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['terms' => 'array', 'is_agreed' => 'boolean', 'answered_at' => 'datetime'];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** A change of the answer or its terms, made outside the system too, no longer fits the seal. */
    public function fingerprint(): string
    {
        // MySQL keeps the names of a JSON column in its own order, MariaDB in ours.
        $terms = array_map('strval', $this->terms);
        ksort($terms);

        return hash_hmac('sha256', (string) json_encode([$this->loan_id, $this->client_id, $this->is_agreed, $terms, $this->code, $this->phone, $this->answered_at->toDateTimeString()]), (string) config('app.key'));
    }

    public function isUntouched(): bool
    {
        return hash_equals($this->seal, $this->fingerprint());
    }
}
