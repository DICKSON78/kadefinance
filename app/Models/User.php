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
use Illuminate\Support\Str;

#[Fillable([
    'name', 'username', 'email', 'phone', 'password',
    'account_type', 'institution_id', 'branch_id', 'is_active', 'last_login_at', 'approval_limit', 'branch_only',
])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @var list<int>|null Asked for many times on one page. */
    private ?array $inDepartments = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'branch_only' => 'boolean',
            'approval_limit' => 'float',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /** The name to greet the user by: "Dr. Asha Juma" is greeted as Asha. */
    public function firstName(): string
    {
        $name = trim($this->name);

        return Str::before(preg_replace('/^((dr|mr|mrs|ms|miss|prof|eng|adv|rev|hon|capt)\b\.?\s+)+/i', '', $name) ?: $name, ' ');
    }

    /** The address of their picture; it changes with the picture, so a browser never shows the old one. */
    public function photoUrl(): ?string
    {
        $photo = (string) ($this->attributes['photo'] ?? '');

        return $photo !== '' ? route('users.photo', ['user' => $this->id, 'v' => substr($photo, -12, 8)], false) : null;
    }

    /** Whether signing in also asks for a code from the user's phone. */
    public function usesTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /** Google or Microsoft accounts that sign this person in. */
    public function workAccounts(): HasMany
    {
        return $this->hasMany(WorkAccount::class);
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
            'Underwriter' => ['underwriter'],
            'Claims Officer' => ['claims_officer'],
            'Auditor' => ['auditor'],
            default => [],
        };
    }

    /** An auditor sees the books and changes nothing but findings, whatever other role they were given. */
    /** @return BelongsToMany<Department, $this> */
    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class);
    }

    /** @return list<int> Departments they work in or head. */
    public function departmentIds(): array
    {
        return $this->inDepartments ??= Department::withoutGlobalScopes()->where('head_id', $this->id)->orWhereHas('people', fn ($query) => $query->whereKey($this->id))->pluck('id')->all();
    }

    public function isAuditor(): bool
    {
        return in_array('auditor', $this->roleCodes(), true);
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
