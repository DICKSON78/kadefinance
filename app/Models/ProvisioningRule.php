<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProvisioningRule extends Model
{
    protected $fillable = [
        'name', 'min_par_days', 'max_par_days', 'provision_percentage',
        'description', 'is_active', 'institution_id', 'created_by',
    ];

    protected $casts = ['is_active' => 'boolean'];

    public function institution()
    {
        return $this->belongsTo(\App\Models\Institution::class);
    }
}
