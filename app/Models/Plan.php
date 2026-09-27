<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'name', 'code', 'monthly_price',
        'annual_discount_pct', 'features', 'is_active',
    ];

    protected $casts = [
        'monthly_price' => 'decimal:2',
        'annual_discount_pct' => 'decimal:2',
        'features' => 'array',
        'is_active' => 'boolean',
    ];

    protected function getFeatureDefaults(): array
    {
        return [
            'clients_limit' => 25,
            'branches_limit' => 1,
            'users_limit' => 3,
            'payroll' => true,
            'compliance' => true,
            'vicoba' => true,
            'savings' => true,
            'reports' => true,
            'csv_export' => true,
            'pdf_reports' => false,
            'ai_credit_score' => false,
            'billing_saas' => false,
        ];
    }

    public function features(): array
    {
        return array_merge($this->getFeatureDefaults(), $this->features ?? []);
    }

    public function isFeatureEnabled(string $key): bool
    {
        $f = $this->features();
        if (! array_key_exists($key, $f)) {
            return true;
        }
        return (bool) $f[$key];
    }

    public function limit(string $key, int $fallback = 0): int
    {
        $f = $this->features();
        if (! array_key_exists($key, $f)) {
            return $fallback;
        }
        $v = (int) $f[$key];
        return $v < 0 ? PHP_INT_MAX : $v;
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public static function trialPlan(): ?self
    {
        return self::where('is_active', true)->orderBy('monthly_price')->first();
    }
}