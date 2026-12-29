<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a member asks to borrow from the group, before it is given at a meeting. */
class VicobaLoanRequest extends Model
{
    protected $fillable = ['institution_id', 'group_id', 'member_id', 'amount', 'weeks', 'purpose', 'guarantors', 'status', 'requested_on', 'decision_note', 'decided_by', 'decided_at', 'loan_id', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'guarantors' => 'array', 'requested_on' => 'date', 'decided_at' => 'datetime'];

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id');
    }

    /** @return BelongsTo<VicobaMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(VicobaMember::class, 'member_id');
    }

    /** @return BelongsTo<VicobaLoan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(VicobaLoan::class, 'loan_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
