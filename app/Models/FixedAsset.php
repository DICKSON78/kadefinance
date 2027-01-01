<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Office property: what it cost, who holds it and what it is still worth. */
class FixedAsset extends Model
{
    public const CATEGORIES = ['Furniture', 'Computers', 'Office equipment', 'Motor vehicles', 'Buildings', 'Other'];

    protected $fillable = [
        'institution_id', 'asset_no', 'name', 'category', 'serial_no', 'cost', 'residual_value', 'opening_depreciation',
        'life_months', 'purchased_on', 'depreciates_from', 'payment_method', 'branch_id', 'employee_id', 'location',
        'status', 'disposed_on', 'disposal_proceeds', 'disposal_method', 'disposal_note', 'created_by', 'coa_id', 'accumulated_coa_id',
    ];

    protected $casts = [
        'cost' => 'decimal:2', 'residual_value' => 'decimal:2', 'opening_depreciation' => 'decimal:2', 'disposal_proceeds' => 'decimal:2',
        'life_months' => 'integer', 'purchased_on' => 'date', 'depreciates_from' => 'date', 'disposed_on' => 'date',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function depreciations(): HasMany
    {
        return $this->hasMany(AssetDepreciation::class, 'asset_id');
    }

    public function monthlyDepreciation(): float
    {
        return round(((float) $this->cost - (float) $this->residual_value) / max(1, $this->life_months), 2);
    }

    public function accumulated(): float
    {
        return round((float) $this->opening_depreciation + (float) ($this->depreciations_sum_amount ?? $this->depreciations()->sum('amount')), 2);
    }

    public function bookValue(): float
    {
        return round((float) $this->cost - $this->accumulated(), 2);
    }

    /**
     * Months up to and including the given one that have not been charged yet.
     *
     * @return array<string, float> "2026-01" => amount
     */
    public function depreciationDue(CarbonImmutable $until): array
    {
        $posted = $this->depreciations()->pluck('month')->all();
        $left = round((float) $this->cost - (float) $this->residual_value - (float) $this->opening_depreciation - (float) $this->depreciations()->sum('amount'), 2);
        $due = [];

        for ($month = CarbonImmutable::parse($this->depreciates_from)->startOfMonth(); $left > 0 && $month <= $until; $month = $month->addMonth()) {
            $key = $month->format('Y-m');

            if (! in_array($key, $posted, true)) {
                // The last month takes the cents that rounding left over.
                $amount = $left - $this->monthlyDepreciation() < 0.05 * $this->monthlyDepreciation() ? $left : min($left, $this->monthlyDepreciation());
                $due[$key] = round($amount, 2);
                $left = round($left - $amount, 2);
            }
        }

        return $due;
    }
}
