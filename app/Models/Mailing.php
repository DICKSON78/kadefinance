<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A report or statements that go out by email on fixed days. */
class Mailing extends Model
{
    public const REPEATS = ['daily' => 'Every day', 'weekly' => 'Every week', 'fortnightly' => 'Every two weeks', 'monthly' => 'Every month', 'quarterly' => 'Every three months'];

    protected $fillable = ['institution_id', 'name', 'kind', 'saved_report_id', 'emails', 'loan_product_id', 'subject', 'message', 'repeats', 'next_on', 'is_active', 'last_sent_at', 'last_count', 'last_problem', 'created_by'];

    protected $casts = ['emails' => 'array', 'next_on' => 'date', 'is_active' => 'boolean', 'last_sent_at' => 'datetime'];

    /** @return BelongsTo<SavedReport, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(SavedReport::class, 'saved_report_id');
    }

    /** @return BelongsTo<LoanProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(LoanProduct::class, 'loan_product_id');
    }
}
