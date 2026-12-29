<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one step of the nightly work did, so a night that failed is seen. */
class NightlyRun extends Model
{
    protected $fillable = ['ran_for', 'step', 'done', 'failed', 'problems'];

    protected $casts = ['ran_for' => 'date'];
}
