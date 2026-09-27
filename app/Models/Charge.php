<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Charge extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'code', 'charge_type', 'amount', 'percentage',
        'collection_type', 'payment_mode', 'income_account_id', 'receivable_account_id',
        'is_penalty', 'is_active', 'module', 'product_id', 'description',
        'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = ['is_penalty' => 'boolean', 'is_active' => 'boolean'];

    public function applications()
    {
        return $this->hasMany(ChargeApplication::class);
    }
}