<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message that waits to be sent, or was. */
class OutgoingMessage extends Model
{
    protected $fillable = ['institution_id', 'campaign_id', 'client_id', 'loan_id', 'channel', 'subject', 'text', 'status', 'sent_at', 'savings_account_id', 'statement_month'];

    protected $casts = ['sent_at' => 'datetime', 'statement_month' => 'date'];

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
