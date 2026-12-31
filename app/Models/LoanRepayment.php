<?php

namespace App\Models;

use App\Services\JournalPoster;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LoanRepayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'loan_id', 'payment_no', 'payment_date',
        'amount', 'principal', 'interest', 'fees', 'penalty',
        'payment_method', 'notes', 'journal_id', 'created_by',
        'center_meeting_id', 'savings_transaction_id', 'payment_file_id', 'reference', 'fx_rate',
        'sequence', 'excess_to', 'partner_principal', 'partner_interest', 'partner_fees',
        'state_before', 'reversed_at', 'reversed_by', 'reversal_reason',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'state_before' => 'array',
        'reversed_at' => 'datetime',
    ];

    /** Belongs to the loan's institution even when created without a signed-in user. */
    protected static function booted(): void
    {
        // A reversed payment never happened as far as balances and reports go.
        static::addGlobalScope('not_reversed', fn (Builder $query) => $query->whereNull($query->qualifyColumn('reversed_at')));

        static::creating(function (self $model): void {
            $model->institution_id ??= Loan::withoutGlobalScopes()->whereKey($model->loan_id)->value('institution_id');
        });
    }

    public function loan()
    {
        return $this->belongsTo(Loan::class);
    }

    /** The journal posted for this payment. */
    public function journal(): ?JournalEntry
    {
        return app(JournalPoster::class)->existing('loan_repayment', $this->id);
    }

    public function savingsTransaction()
    {
        return $this->belongsTo(SavingsTransaction::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
