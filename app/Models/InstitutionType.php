<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InstitutionType extends Model
{
    use HasFactory;

    public const INSURER = 'BIMA';

    public const VICOBA = 'VICOBA';

    /** What people call each type, and what it does. The stored name stays the Bank of Tanzania tier. */
    public const ABOUT = [
        'Tier 2' => ['Microfinance company', 'Lends its own money, takes no deposits'],
        'Tier 3' => ['SACCOS', 'Members save and borrow together'],
        'Tier 4' => ['Community group', 'Small group that lends to its members'],
        self::VICOBA => ['VICOBA', 'Village savings group: shares, loans, share-out'],
        self::INSURER => ['BIMA', 'Insurance company'],
    ];

    protected $fillable = ['name', 'code', 'requires_bot_details', 'sort_order', 'is_active'];

    protected $casts = [
        'requires_bot_details' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
