<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterestPosting extends Model
{
    protected $fillable = [
        'product_id', 'posting_date', 'period_start', 'period_end',
        'total_accounts', 'total_interest', 'status',
        'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = [
        'posting_date' => 'date',
        'period_start' => 'date',
        'period_end' => 'date',
    ];

    public function product()
    {
        return $this->belongsTo(SavingsProduct::class, 'product_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
