<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'code', 'description', 'is_system', 'is_active', 'institution_id'];

    protected $casts = ['is_system' => 'boolean', 'is_active' => 'boolean'];

    /** @param  Builder<Role>  $query */
    public function scopeOwnedBy(Builder $query, ?int $institutionId): void
    {
        $query->whereNotNull('institution_id')->where('institution_id', $institutionId);
    }

    /** @param  Builder<Role>  $query */
    public function scopeVisibleTo(Builder $query, ?int $institutionId): void
    {
        $query->where(fn (Builder $either) => $either->whereNull('institution_id')->orWhere('institution_id', $institutionId));
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'user_roles')->withTimestamps();
    }

    public function permissions()
    {
        return $this->hasMany(RolePermission::class);
    }
}
