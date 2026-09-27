<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Collateral extends Model
{
    use HasFactory;

    protected $fillable = [
        'loan_id', 'collateral_type_id', 'description', 'value',
        'valuation_date', 'document_ref', 'status', 'released_at',
        'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = [
        'valuation_date' => 'date',
        'released_at' => 'datetime',
    ];

    public function loan()
    {
        return $this->belongsTo(Loan::class);
    }

    public function type()
    {
        return $this->belongsTo(CollateralType::class, 'collateral_type_id');
    }
}