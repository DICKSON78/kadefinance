<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Whether a client is who they say they are. */
class ClientCheck extends Model
{
    public const SEEN = ['id_seen' => 'The original ID was seen', 'face_matches' => 'The person is the one on the ID', 'address_seen' => 'The address was visited or proved', 'lists_checked' => 'Looked up on the sanctions lists'];

    public const RISKS = ['Low' => 'Low', 'Medium' => 'Medium', 'High' => 'High'];

    protected $guarded = ['id'];

    protected $casts = ['checked_on' => 'date', 'next_on' => 'date', 'passed' => 'boolean', 'id_seen' => 'boolean', 'face_matches' => 'boolean', 'address_seen' => 'boolean', 'lists_checked' => 'boolean'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
