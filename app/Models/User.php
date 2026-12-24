<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name', 'username', 'email', 'phone', 'password',
    'account_type', 'institution_id', 'branch_id', 'is_active', 'last_login_at',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
        ];
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')->withTimestamps();
    }

    public function hasRole(string $code): bool
    {
        return $this->roles()->where('code', $code)->exists();
    }

    /**
     * Role codes that decide what the user may do (config/permissions.php).
     * Users created before roles were assigned fall back to their account type.
     *
     * @return list<string>
     */
    public function roleCodes(): array
    {
        $codes = $this->roles->pluck('code')->all();

        if ($codes !== []) {
            return $codes;
        }

        return match ($this->account_type) {
            'Admin', 'Director' => ['director'],
            'Loan Officer' => ['loan_officer'],
            'Cashier' => ['cashier'],
            'Accountant' => ['accountant'],
            default => [],
        };
    }

    public function isSuperAdmin(): bool
    {
        return $this->account_type === 'Super' || $this->roles->contains('code', 'super_admin');
    }

    public function assignedBranches(): HasMany
    {
        return $this->hasMany(Branch::class, 'branch_id');
    }

    public function isAdministrator(): bool
    {
        return $this->isSuperAdmin() || in_array('director', $this->roleCodes(), true);
    }
}
