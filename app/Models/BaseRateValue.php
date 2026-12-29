<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BaseRateValue extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['starts_on' => 'date', 'rate' => 'float'];
}
