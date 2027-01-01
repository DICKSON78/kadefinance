<?php

namespace App\Models;

use App\Support\AppAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One choice of an institution: this role, or this person, sees an app or does not. */
class AppRule extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['allowed' => 'boolean'];

    protected static function booted(): void
    {
        $forget = fn () => app(AppAccess::class)->forget();
        static::saved($forget);
        static::deleted($forget);
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
