<?php

namespace App\Models;

use App\Models\Scopes\InstitutionScope;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;

class BankReconciliation extends Model
{
    protected $guarded = [];

    protected $casts = [
        'started_at' => 'date',
        'ended_at' => 'date',
        'opening_balance' => 'float',
        'cleared_amount' => 'float',
        'closing_balance' => 'float',
        'difference' => 'float',
        'transactions' => 'array',
        'reconciled' => 'boolean',
    ];

    protected static function booted()
    {
        static::addGlobalScope(new InstitutionScope);
        static::creating(function ($model) {
            if ($model->institution_id === null) {
                $model->institution_id = Tenant::idForCreate();
            }
        });
    }

    public function coa()
    {
        return $this->belongsTo(Coa::class);
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }
}