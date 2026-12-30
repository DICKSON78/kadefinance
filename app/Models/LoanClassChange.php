<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The day a loan went from one class of risk to another, and why. */
class LoanClassChange extends Model
{
    protected $fillable = ['institution_id', 'loan_id', 'from_class', 'to_class', 'is_worse', 'days_late', 'principal', 'reason', 'changed_on', 'created_by'];

    protected $casts = ['changed_on' => 'date', 'is_worse' => 'boolean'];

    /** @return BelongsTo<Loan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
