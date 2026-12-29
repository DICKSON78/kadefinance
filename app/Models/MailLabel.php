<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A label an institution made for its mail. */
class MailLabel extends Model
{
    public const COLOURS = ['#8FC1E3', '#6E72A8', '#FCC077', '#F69872', '#2F5D5B', '#C97B84', '#7FB069', '#9A8C98'];

    protected $guarded = ['id'];
}
