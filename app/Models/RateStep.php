<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The yearly rate of a deposit from a number of days and an amount on. */
class RateStep extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['from_amount' => 'float', 'rate' => 'float'];
}
