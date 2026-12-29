<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One message for one address. It is written together with the work it tells of, and sent afterwards. */
class WebhookDelivery extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['payload' => 'array', 'next_try_at' => 'datetime', 'sent_at' => 'datetime'];

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id');
    }
}
