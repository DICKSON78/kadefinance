<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Institution extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'code', 'phone', 'email', 'address', 'logo',
        'region_id', 'district_id', 'is_active', 'settings',
        'mfi_tier', 'bot_license_no', 'bot_registration_date', 'tin_no', 'bot_supervision',
        'onboarding_complete',
    ];

    protected $casts = [
        'settings' => 'array',
        'is_active' => 'boolean',
        'bot_registration_date' => 'date',
        'onboarding_complete' => 'boolean',
    ];

    public function currentSubscription()
    {
        return $this->hasOne(Subscription::class)->latestOfMany();
    }

    public function plan(): ?Plan
    {
        $sub = $this->currentSubscription()->with('plan')->first();
        return $sub?->plan ?? Plan::trialPlan();
    }

    public function activeFeatures(): array
    {
        $plan = $this->plan();
        return $plan ? $plan->features() : (new Plan)->features();
    }

    public function isFeatureEnabled(string $key): bool
    {
        $sub = $this->currentSubscription()->first();
        if (! $sub || ! $sub->isActive()) {
            $plan = Plan::where('is_active', true)->orderBy('monthly_price')->first();
            return $plan ? $plan->isFeatureEnabled($key) : true;
        }
        return $sub->plan->isFeatureEnabled($key);
    }

    public function apps()
    {
        return $this->hasMany(InstitutionApps::class);
    }

    // Odoo-style Mini-Apps: an app is available when the plan allows it,
    // and installed unless the tenant explicitly uninstalled it (App Store).
    public function appInstalled(string $key): bool
    {
        $def = config('apps.' . $key);
        if (! $def) {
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
        $row = $this->apps()->where('app_key', $key)->first();
        if (! $row) {
            return true; // available + not touched => installed by default
        }
        return (bool) $row->installed;
    }

    public function availableApps(): array
    {
        return collect(config('apps'))->filter(fn ($app) => ($app['install'] ?? 'side') !== 'core')
            ->mapWithKeys(function ($app, $key) {
                $feature = $app['feature'] ?? null;
                return [$key => ($feature === null || $this->isFeatureEnabled($feature))];
            })
            ->all();
    }

    public function installedApps(): array
    {
        return collect(config('apps'))
            ->filter(fn ($app, $key) => $this->appInstalled($key))
            ->sortBy(fn ($app) => $app['menu-order'] ?? 999)
            ->all();
    }

    public function toggleApp(string $key, bool $install): bool
    {
        $row = $this->apps()->firstOrNew(['app_key' => $key]);
        $row->installed = $install;
        $row->installed_at = $install ? now() : $row->installed_at;
        $row->uninstalled_at = $install ? null : now();
        $row->save();
        return (bool) $row->installed;
    }

    public function limit(string $key): int
    {
        $sub = $this->currentSubscription()->first();
        if (! $sub || ! $sub->isActive()) {
            $plan = Plan::where('is_active', true)->orderBy('monthly_price')->first();
            return $plan ? $plan->limit($key) : PHP_INT_MAX;
        }
        return $sub->plan->limit($key);
    }

    public function branches()
    {
        return $this->hasMany(Branch::class);
    }

    public function region()
    {
        return $this->belongsTo(Region::class);
    }

    public function district()
    {
        return $this->belongsTo(District::class);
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