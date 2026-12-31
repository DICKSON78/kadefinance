<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One link of the chain over the journals or the audit trail of an institution (App\Services\AuditSeals). */
class AuditSeal extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['created_at' => 'datetime', 'left_out' => 'array', 'came_later' => 'array'];
}
