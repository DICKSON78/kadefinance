<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Money an employee spent for the office and asks back. Paying it makes an expense like any other. */
class StaffClaim extends Model
{
    protected $fillable = ['institution_id', 'employee_id', 'spent_on', 'description', 'amount', 'status', 'expense_id', 'decision_note', 'decided_by', 'decided_at', 'created_by'];

    protected $casts = ['spent_on' => 'date', 'amount' => 'float', 'decided_at' => 'datetime'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest('id');
    }

    /** A payment taken back in the books is no longer a payment. */
    public function standing(): string
    {
        return $this->status === 'Paid' && $this->expense?->reversed_at ? 'Reversed' : $this->status;
    }
}
