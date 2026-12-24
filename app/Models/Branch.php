<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'code', 'short_name', 'address', 'phone', 'email', 'institution_id', 'region_id', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function region()
    {
        return $this->belongsTo(Region::class);
    }

    public function clients()
    {
        return $this->hasMany(Client::class);
    }

    public function loans()
    {
        return $this->hasMany(Loan::class);
    }
}
