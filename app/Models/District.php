<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class District extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['name', 'code', 'region_id', 'is_listed'];

    protected $casts = ['is_listed' => 'boolean'];

    public function region()
    {
        return $this->belongsTo(Region::class);
    }

    public function wards()
    {
        return $this->hasMany(Ward::class);
    }

    public function clients()
    {
        return $this->hasMany(Client::class);
    }
}
