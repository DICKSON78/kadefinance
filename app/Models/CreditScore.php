<?php

namespace App\Models;

use App\Models\Scopes\InstitutionScope;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CreditScore extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'factors' => 'array',
        'score' => 'integer',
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

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function loan()
    {
        return $this->belongsTo(Loan::class);
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function generatedBy()
    {
        return $this->belongsTo(User::class, 'generated_by');
    }
}