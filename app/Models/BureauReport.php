<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a credit bureau says about a client. */
class BureauReport extends Model
{
    public const FIGURES = ['score' => 'Score', 'open_loans' => 'Open loans', 'total_debt' => 'Owed in all (TZS)', 'late_amount' => 'Late (TZS)', 'worst_days_late' => 'Most days late', 'defaults' => 'Loans never repaid'];

    protected $guarded = ['id'];

    protected $casts = ['reported_on' => 'date', 'is_fetched' => 'boolean', 'total_debt' => 'float', 'late_amount' => 'float'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
