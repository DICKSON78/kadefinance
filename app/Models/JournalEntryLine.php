<?php

namespace App\Models;

use App\Services\Currencies;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class JournalEntryLine extends Model
{
    use HasFactory;

    protected $fillable = [
        'journal_id', 'coa_id', 'debit', 'credit', 'memo', 'client_id', 'loan_id', 'fx_amount',
    ];

    /** On an account of another currency each line also says what moved in that currency. */
    protected static function booted(): void
    {
        static::creating(function (self $line): void {
            if ($line->fx_amount !== null || ! $line->coa_id || ! $currency = app(Currencies::class)->ofAccount((int) $line->coa_id)) {
                return;
            }
            $journal = JournalEntry::withoutGlobalScopes()->findOrFail($line->journal_id);
            $line->fx_amount = Currencies::amount((float) $line->debit - (float) $line->credit, Currencies::rate((int) $journal->institution_id, $currency, $journal->entry_date));
        });
    }

    /** What the bank saw: in the currency of the account. */
    public function moved(): float
    {
        return round((float) ($this->fx_amount ?? $this->debit - $this->credit), 2);
    }

    public function journal()
    {
        return $this->belongsTo(JournalEntry::class, 'journal_id');
    }

    public function coa()
    {
        return $this->belongsTo(Coa::class, 'coa_id');
    }
}
