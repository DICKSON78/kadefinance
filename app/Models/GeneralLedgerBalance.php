<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GeneralLedgerBalance extends Model
{
    protected $fillable = [
        'coa_id', 'period', 'beginning_balance', 'total_debits',
        'total_credits', 'ending_balance', 'institution_id', 'branch_id',
    ];

    public function coa()
    {
        return $this->belongsTo(\App\Models\Coa::class, 'coa_id');
    }
}
