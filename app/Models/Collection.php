<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Collection extends Model
{
    protected $fillable = [
        'loan_id', 'client_id', 'days_overdue', 'aging_bucket', 'total_overdue',
        'collection_officer_id', 'strategy', 'last_action_date', 'last_action_note',
        'promise_date', 'promise_amount', 'promise_kept', 'status',
    ];

    protected $casts = [
        'last_action_date' => 'datetime',
        'promise_date' => 'date',
    ];

    public function loan()
    {
        return $this->belongsTo(\App\Models\Loan::class);
    }

    public function client()
    {
        return $this->belongsTo(\App\Models\Client::class);
    }
}
