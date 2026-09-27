<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Center extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'code', 'meeting_frequency', 'meeting_day', 'meeting_time',
        'address', 'institution_id', 'branch_id', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function members()
    {
        return $this->belongsToMany(Client::class, 'center_members')->withTimestamps();
    }

    public function groups()
    {
        return $this->hasMany(Group::class);
    }

    public function meetings()
    {
        return $this->hasMany(CenterMeeting::class);
    }
}