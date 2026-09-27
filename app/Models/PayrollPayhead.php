<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayrollPayhead extends Model
{
    use HasFactory;

    protected $fillable = [
        'code', 'name', 'type', 'category', 'is_taxable', 'is_pf_applicable',
        'default_amount', 'is_percentage', 'percentage_of', 'percentage_value',
        'coa_id', 'status', 'institution_id', 'created_by',
    ];

    protected $casts = [
        'is_taxable' => 'boolean',
        'is_pf_applicable' => 'boolean',
        'is_percentage' => 'boolean',
        'default_amount' => 'decimal:2',
    ];

    public function percentageOf()
    {
        return $this->belongsTo(PayrollPayhead::class, 'percentage_of');
    }

    public function coa()
    {
        return $this->belongsTo(Coa::class, 'coa_id');
    }
}