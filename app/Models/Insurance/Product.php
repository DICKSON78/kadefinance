<?php

namespace App\Models\Insurance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What the company sells: its price, taxes, commission and how much an underwriter may accept alone. */
class Product extends Model
{
    public const CLASSES = [
        'Motor' => 'ph-car', 'Fire' => 'ph-fire', 'Marine' => 'ph-boat', 'Aviation' => 'ph-airplane-tilt', 'Engineering' => 'ph-crane',
        'Accident' => 'ph-first-aid-kit', 'Health' => 'ph-heartbeat', 'Liability' => 'ph-scales', 'Bonds' => 'ph-certificate',
        'Agriculture' => 'ph-plant', 'Oil and gas' => 'ph-gas-pump', 'Miscellaneous' => 'ph-package', 'Life' => 'ph-user-circle', 'Group life' => 'ph-users-three',
    ];

    /** What one insured item is called on the forms, with an example of how it is identified. */
    public const ITEMS = [
        'Motor' => ['Vehicle', 'Registration number'], 'Marine' => ['Vessel or cargo', 'Voyage or vessel number'], 'Aviation' => ['Aircraft', 'Registration number'],
        'Health' => ['Member', 'Identity number'], 'Life' => ['Insured person', 'Identity number'], 'Group life' => ['Member', 'Identity number'],
        'Accident' => ['Insured person', 'Identity number'], 'Bonds' => ['Contract', 'Contract number'],
    ];

    protected $table = 'ins_products';

    protected $guarded = ['id'];

    protected $casts = [
        'rate' => 'decimal:4',
        'min_premium' => 'decimal:2',
        'commission_rate' => 'decimal:4',
        'vat_rate' => 'decimal:4',
        'levy_rate' => 'decimal:4',
        'stamp_duty' => 'decimal:2',
        'excess_rate' => 'decimal:4',
        'excess_min' => 'decimal:2',
        'authority_limit' => 'decimal:2',
        'ibnr_rate' => 'decimal:4',
        'is_active' => 'boolean',
    ];

    public function policies(): HasMany
    {
        return $this->hasMany(Policy::class, 'product_id');
    }

    /** Cover on a person instead of a thing: it names beneficiaries. */
    public function isMotor(): bool
    {
        return $this->getAttribute('class') === 'Motor';
    }

    public function isLife(): bool
    {
        return in_array($this->getAttribute('class'), ['Life', 'Group life'], true);
    }

    /** The part of a loss the insured carries. */
    public function excessOn(float $loss): float
    {
        return round(min($loss, max($loss * (float) $this->excess_rate / 100, (float) $this->excess_min)), 2);
    }
}
