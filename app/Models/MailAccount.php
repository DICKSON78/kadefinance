<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How far the incoming mail of an institution was read, and what went wrong last. Its address and password are settings. */
class MailAccount extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['checked_at' => 'datetime'];
}
