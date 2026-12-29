<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Words of a letter with places for a client's or a loan's own figures. */
class LetterTemplate extends Model
{
    public const ABOUT = ['client' => 'A client', 'loan' => 'A loan'];

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];
}
