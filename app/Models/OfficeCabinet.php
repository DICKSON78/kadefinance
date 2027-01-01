<?php

namespace App\Models;

use App\Models\Concerns\HasLock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A cabinet of the office. Whoever holds none of its roles and works in none of its departments does not learn that it is there. */
class OfficeCabinet extends Model
{
    use HasLock;

    public const ICONS = ['ph-archive', 'ph-handshake', 'ph-identification-card', 'ph-envelope-simple', 'ph-seal-check', 'ph-book-open-text', 'ph-calculator', 'ph-house-line', 'ph-gavel', 'ph-car', 'ph-bank', 'ph-shield-check', 'ph-users-three', 'ph-package', 'ph-graduation-cap', 'ph-briefcase'];

    /** What a new institution begins with: name, about, icon, roles. */
    public const FIRST = [
        ['Contracts', 'Suppliers, services, partners and lenders', 'ph-handshake', ['director', 'accountant', 'auditor']],
        ['Staff', 'Contracts of employment, letters and warnings', 'ph-identification-card', ['director', 'accountant', 'auditor']],
        ['Letters', 'Letters received, and copies of those sent', 'ph-envelope-simple', null],
        ['Licences and registration', 'Licences, TIN, registration and permits', 'ph-seal-check', null],
        ['Policies and forms', 'Rules of the office and blank forms', 'ph-book-open-text', null],
        ['Finance and tax', 'Tax returns, bank letters and audit reports', 'ph-calculator', ['director', 'accountant', 'auditor']],
        ['Property and rent', 'Leases, title deeds, vehicles and insurance', 'ph-house-line', ['director', 'accountant', 'auditor']],
        ['Board and owners', 'Minutes, resolutions and shares', 'ph-gavel', ['director', 'auditor']],
    ];

    /** Kind of a file => the mark of the cabinet it usually goes to, whatever the cabinet is called now. */
    public const USUAL = ['contract' => 'ph-handshake', 'staff' => 'ph-identification-card', 'letter_in' => 'ph-envelope-simple', 'letter_out' => 'ph-envelope-simple', 'licence' => 'ph-seal-check', 'policy' => 'ph-book-open-text', 'finance' => 'ph-calculator', 'property' => 'ph-house-line', 'minutes' => 'ph-gavel'];

    protected $fillable = ['institution_id', 'name', 'about', 'icon', 'roles', 'departments', 'place'];

    protected $attributes = ['icon' => 'ph-archive', 'place' => 0];

    protected $casts = ['roles' => 'array', 'departments' => 'array', 'place' => 'integer'];

    /** @return HasMany<OfficeFolder, $this> */
    public function folders(): HasMany
    {
        return $this->hasMany(OfficeFolder::class)->orderBy('name');
    }

    /** @return HasMany<OfficeFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(OfficeFile::class);
    }

    public function isForAll(): bool
    {
        return empty($this->roles) && empty($this->departments);
    }

    public function opensFor(User $user): bool
    {
        return $user->can('files.manage') || $this->isForAll() || array_intersect($this->roles ?? [], $user->roleCodes()) !== [] || array_intersect($this->departments ?? [], $user->departmentIds()) !== [];
    }

    /** @param  Builder<self>  $query */
    public function scopeOpenTo(Builder $query, User $user): void
    {
        if (! $user->can('files.manage')) {
            $query->where(function (Builder $any) use ($user): void {
                $any->where(fn (Builder $all) => $all->whereNull('roles')->whereNull('departments'));
                foreach ($user->roleCodes() as $code) {
                    $any->orWhereJsonContains('roles', $code);
                }
                foreach ($user->departmentIds() as $id) {
                    $any->orWhereJsonContains('departments', $id);
                }
            });
        }
    }
}
