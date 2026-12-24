<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Budget extends Model
{
    protected $fillable = ['institution_id', 'coa_id', 'year', 'amount'];

    protected $casts = ['amount' => 'float', 'year' => 'integer'];
}
