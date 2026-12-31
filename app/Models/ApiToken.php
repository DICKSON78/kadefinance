<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A key another system uses to work here. It acts as the person who made it and never does more than they may. Only its hash is kept. */
class ApiToken extends Model
{
    /** What a key may do => the right its owner must have as well. */
    public const ABILITIES = [
        'read' => ['label' => 'Read borrowers, loans, savings and policies', 'needs' => null],
        'clients.write' => ['label' => 'Add borrowers', 'needs' => 'clients.manage'],
        'payments.write' => ['label' => 'Record loan payments', 'needs' => 'loans.repay'],
        'savings.write' => ['label' => 'Record savings deposits', 'needs' => 'savings.transact'],
        'leads.write' => ['label' => 'Add leads', 'needs' => 'clients.manage'],
    ];

    protected $fillable = ['user_id', 'institution_id', 'token', 'hint', 'name', 'permissions', 'last_used_at', 'expires_at', 'is_active'];

    protected $hidden = ['token'];

    protected $casts = ['permissions' => 'array', 'last_used_at' => 'datetime', 'expires_at' => 'datetime', 'is_active' => 'boolean'];

    /** @return array{0: self, 1: string} The record, and the key itself, which is shown once. */
    public static function issue(User $user, int $institutionId, string $name, array $permissions, ?\DateTimeInterface $expiresAt): array
    {
        $key = 'fd_'.Str::random(48);

        return [self::create([
            'user_id' => $user->id, 'institution_id' => $institutionId, 'token' => self::hash($key), 'hint' => substr($key, 0, 7), 'name' => $name,
            'permissions' => array_values($permissions), 'expires_at' => $expiresAt, 'is_active' => true,
        ]), $key];
    }

    public static function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    public function works(): bool
    {
        return $this->is_active && ! $this->expires_at?->isPast();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }
}
