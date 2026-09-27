<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExpenseType extends Model
{
    protected $fillable = ['name', 'code', 'coa_id', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];
}
