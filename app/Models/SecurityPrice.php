<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one unit of a security cost on a day. */
class SecurityPrice extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['priced_on' => 'date', 'price' => 'float'];
}
