<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who looked after a loan before, and from when somebody else does. */
class LoanOfficerChange extends Model
{
    protected $fillable = ['institution_id', 'loan_id', 'from_id', 'to_id', 'changed_on', 'reason', 'created_by'];

    protected $casts = ['changed_on' => 'date'];

    /** @return BelongsTo<Loan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /** @return BelongsTo<User, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_id');
    }

    /** @return BelongsTo<User, $this> */
    public function to(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_id');
    }
}
