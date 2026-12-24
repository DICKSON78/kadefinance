<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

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

    /** Record what the signed-in user did to a record of an institution. */
    public static function record(string $action, Model $entity, ?string $code, string $summary): void
    {
        self::create([
            'user_id' => Auth::id(),
            'username' => Auth::user()?->username ?? 'system',
            'action' => $action,
            'entity_type' => class_basename($entity),
            'entity_id' => $entity->getKey(),
            'entity_code' => $code,
            'summary' => $summary,
            'ip_address' => request()->ip(),
            'institution_id' => $entity->getAttribute('institution_id'),
        ]);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
