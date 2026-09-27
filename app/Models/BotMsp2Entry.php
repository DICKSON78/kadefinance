<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BotMsp2Entry extends Model
{
    use HasFactory;

    protected $fillable = ['return_id', 'report', 'reference_type', 'reference_id', 'reference_label', 'data'];

    protected $casts = [
        'data' => 'array',
    ];

    public function return()
    {
        return $this->belongsTo(BotMsp2Return::class, 'return_id');
    }
}