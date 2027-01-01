<?php

namespace App\Models;

use App\Models\Concerns\HasLocation;
use App\Support\AppRegistry;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Institution extends Model
{
    use HasFactory, HasLocation;

    protected $fillable = [
        'name', 'code', 'phone', 'email', 'address', 'logo',
        'region_id', 'district_id', 'ward_id', 'street_id', 'is_active', 'settings',
        'mfi_tier', 'bot_license_no', 'bot_registration_date', 'tin_no', 'bot_supervision',
        'onboarding_complete',
    ];

    protected $casts = [
        'settings' => 'array',
        'is_active' => 'boolean',
        'bot_registration_date' => 'date',
        'onboarding_complete' => 'boolean',
    ];

    /** The plan in use. One that still awaits its first payment is not in use yet. */
    public function currentSubscription()
    {
        return $this->hasOne(Subscription::class)
            ->ofMany(['id' => 'max'], fn ($query) => $query->whereNotIn('status', ['Pending', 'Cancelled']));
    }

    /** A plan that lapsed, or was never chosen, falls back to the cheapest one. */
    public function plan(): ?Plan
    {
        $subscription = $this->currentSubscription;

        return $subscription?->isActive() ? $subscription->plan : Tenant::firstPlan();
    }

    public function isFeatureEnabled(string $key): bool
    {
        return $this->plan()?->isFeatureEnabled($key) ?? true;
    }

    public function apps()
    {
        return $this->hasMany(InstitutionApps::class);
    }

    /** An insurance company does no lending: it works in its own app and sees none of the lending ones. */
    public function isInsurer(): bool
    {
        return $this->mfi_tier === InstitutionType::INSURER;
    }

    // Odoo-style Mini-Apps: an app is available when the plan allows it,
    // and installed unless the tenant explicitly uninstalled it (App Store).
    public function appInstalled(string $key): bool
    {
        $def = config('apps.'.$key);
        if (! $def) {
            return false;
        }
        if (! AppRegistry::suits($def, $this)) {
            return false;
        }
        if (($def['install'] ?? 'side') === 'core') {
            return true;
        }
        $feature = $def['feature'] ?? null;
        $available = $feature === null || $this->isFeatureEnabled($feature);
        if (! $available) {
            return false;
        }
        $row = $this->apps->firstWhere('app_key', $key);
        if (! $row) {
            return true; // available + not touched => installed by default
        }

        return (bool) $row->installed;
    }

    public function toggleApp(string $key, bool $install): bool
    {
        $row = $this->apps()->firstOrNew(['app_key' => $key]);
        $row->installed = $install;
        $row->installed_at = $install ? now() : $row->installed_at;
        $row->uninstalled_at = $install ? null : now();
        $row->save();
        $this->unsetRelation('apps');

        return (bool) $row->installed;
    }

    public function limit(string $key): int
    {
        $most = $this->plan()?->limit($key) ?? PHP_INT_MAX;

        // Room that was bought or given on top of the plan.
        return $key === 'branches_limit' && $most < PHP_INT_MAX ? $most + (int) $this->extra_branches : $most;
    }

    public function branches()
    {
        return $this->hasMany(Branch::class);
    }

    public function clients()
    {
        return $this->hasMany(Client::class);
    }

    public function loans()
    {
        return $this->hasMany(Loan::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function invoices()
    {
        return $this->hasMany(BillingInvoice::class);
    }

    public function bankAccounts()
    {
        return $this->hasMany(BankAccount::class);
    }
}
