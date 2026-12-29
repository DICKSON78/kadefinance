<?php

namespace App\Models;

use App\Models\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cash that one branch sends to another. Until it is counted there, it is on the way. */
class BranchTransfer extends Model
{
    public const ON_THE_WAY = 'On_The_Way';

    /** Where money can leave from or go into. */
    public const PLACES = ['Cash' => 'Cash', 'Bank' => 'Bank account', 'Mobile_Money' => 'Mobile money'];

    protected $fillable = ['transfer_no', 'institution_id', 'from_branch_id', 'to_branch_id', 'amount', 'sent_from', 'received_into', 'sent_on', 'received_on', 'status', 'note', 'sent_by', 'received_by'];

    protected $casts = ['sent_on' => 'date', 'received_on' => 'date', 'amount' => 'float'];

    /** @return BelongsTo<Branch, $this> */
    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id')->withoutGlobalScope(BranchScope::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id')->withoutGlobalScope(BranchScope::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
