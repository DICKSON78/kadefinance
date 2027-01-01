<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Budget extends Model
{
    protected $fillable = ['institution_id', 'coa_id', 'year', 'amount', 'branch_id', 'months'];

    protected $casts = ['amount' => 'float', 'year' => 'integer', 'months' => 'array'];
}
