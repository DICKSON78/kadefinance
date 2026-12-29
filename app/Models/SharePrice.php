<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one share costs from a day on. */
class SharePrice extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['starts_on' => 'date'];
}
