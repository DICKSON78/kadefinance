<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayeBand extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'band_from', 'band_to', 'rate_pct', 'description',
    ];

    protected $casts = [
        'band_from' => 'decimal:2',
        'band_to' => 'decimal:2',
        'rate_pct' => 'decimal:2',
    ];

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }
}