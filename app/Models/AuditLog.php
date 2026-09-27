<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $fillable = [
        'user_id', 'username', 'action', 'entity_type', 'entity_id',
        'entity_code', 'summary', 'old_values', 'new_values',
        'ip_address', 'user_agent', 'institution_id',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class);
    }
}
