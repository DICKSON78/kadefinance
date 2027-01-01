<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One message to many clients. */
class Campaign extends Model
{
    /** Speaks of the client's own loan or savings. */
    public const SERVICE = 'Service';

    /** Praises a product or brings news: only to those who agreed (regulation 39, GN 884 of 2019). */
    public const OFFER = 'Offer';

    public const KINDS = [self::SERVICE => 'About their own account', self::OFFER => 'An offer or news'];

    public const CHANNELS = ['sms' => 'SMS', 'email' => 'Email', 'both' => 'SMS and email'];

    public const REPEATS = ['once' => 'Once', 'daily' => 'Every day', 'weekly' => 'Every week', 'monthly' => 'Every month', 'quarterly' => 'Every three months', 'yearly' => 'Every year'];

    /** Who gets it. */
    public const AUDIENCES = [
        'all' => 'All active clients', 'borrowers' => 'Clients with a running loan', 'late' => 'Clients who are late', 'due' => 'Clients with an installment coming', 'approved' => 'Clients whose loan waits to be paid out',
        'finished' => 'Clients who paid off a loan', 'never' => 'Clients who never had a loan', 'savers' => 'Clients with savings', 'sleeping' => 'Clients with sleeping savings', 'birthday' => 'Clients whose birthday it is',
    ];

    /** What can set a message off by itself. */
    public const EVENTS = [
        'client.created' => 'The client was added', 'loan.approved' => 'The loan was approved', 'loan.rejected' => 'The loan was refused', 'loan.disbursed' => 'The loan was paid out', 'loan.repaid' => 'A payment came in',
        'loan.payment_reversed' => 'A payment was reversed', 'loan.paused' => 'Payments were paused', 'loan.restructured' => 'The loan got new terms', 'loan.written_off' => 'The loan was written off', 'savings.deposit' => 'Savings were paid in', 'savings.withdrawal' => 'Savings were taken out',
    ];

    protected $fillable = ['institution_id', 'kind', 'name', 'channel', 'subject', 'message', 'audience', 'filters', 'event', 'repeats', 'next_at', 'status', 'last_ran_at', 'created_by'];

    protected $casts = ['filters' => 'array', 'next_at' => 'datetime', 'last_ran_at' => 'datetime'];

    /** @return HasMany<OutgoingMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(OutgoingMessage::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
