<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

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

    /** What was written down is never changed or removed. */
    protected static function booted(): void
    {
        static::updating(fn (): never => throw new \LogicException('The audit trail cannot be changed.'));
        static::deleting(fn (): never => throw new \LogicException('The audit trail cannot be removed.'));
    }

    /** Record what the signed-in user did to a record of an institution. */
    private static bool $isBySystem = false;

    /** What the system does by itself while somebody has a page open is not written on that person. */
    public static function bySystem(\Closure $work): mixed
    {
        $before = self::$isBySystem;
        self::$isBySystem = true;
        try {
            return $work();
        } finally {
            self::$isBySystem = $before;
        }
    }

    public static function record(string $action, Model $entity, ?string $code, string $summary, ?array $old = null, ?array $new = null): void
    {
        self::create([
            'user_id' => self::$isBySystem ? null : Auth::id(),
            'username' => (self::$isBySystem ? null : Auth::user()?->username) ?? 'system',
            'action' => $action,
            'entity_type' => class_basename($entity),
            'entity_id' => $entity->getKey(),
            'entity_code' => $code,
            'summary' => $summary,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => request()->ip(),
            'institution_id' => $entity instanceof Institution ? $entity->getKey() : $entity->getAttribute('institution_id'),
        ]);
    }

    /** What a saved record was before and is now, as ": phone 0712 to 0713", for a summary. */
    public static function changes(Model $entity): string
    {
        $show = fn (mixed $value): string => is_scalar($value) ? Str::limit((string) $value, 60) : ($value === null ? 'empty' : 'changed');
        $previous = $entity->getPrevious();
        $changes = collect($entity->getChanges())->except(['updated_at', 'photo', 'profile_photo'])
            ->map(fn (mixed $new, string $field) => str_replace('_', ' ', $field).' '.$show($previous[$field] ?? null).' to '.$show($new));

        return $changes->isEmpty() ? '' : ': '.$changes->implode(', ');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
