<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankAccount extends Model
{
    protected $fillable = [
        'name', 'account_number', 'balance', 'bank_name',
        'status', 'institution_id', 'branch_id', 'created_by',
    ];

    public function transactions()
    {
        return $this->hasMany(\App\Models\BankTransaction::class);
    }

    public function institution()
    {
        return $this->belongsTo(\App\Models\Institution::class);
    }
}
