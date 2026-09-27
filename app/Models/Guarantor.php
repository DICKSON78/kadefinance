<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Guarantor extends Model
{
    protected $fillable = [
        'first_name', 'middle_name', 'last_name', 'phone',
        'email', 'address', 'id_type', 'id_number', 'photo',
        'institution_id', 'branch_id', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean'];

    public function getFullNameAttribute()
    {
        return trim(implode(' ', array_filter([
            $this->first_name, $this->middle_name, $this->last_name,
        ])));
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }
}