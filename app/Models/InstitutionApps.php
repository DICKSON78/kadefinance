<?php

namespace App\Models;

use App\Models\Scopes\InstitutionScope;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;

class InstitutionApps extends Model
{
    protected $table = 'institution_apps';

    protected $guarded = [];

    protected $casts = [
        'installed' => 'boolean',
        'installed_at' => 'datetime',
        'uninstalled_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::addGlobalScope(new InstitutionScope);
        static::creating(function ($model) {
            if ($model->institution_id === null) {
                $model->institution_id = Tenant::idForCreate();
            }
            if ($model->installed_at === null && $model->installed) {
                $model->installed_at = now();
            }
        });
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }
}