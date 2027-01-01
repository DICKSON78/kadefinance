<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A rule of a group as it was and as it became, so that nobody can change the rules of a running cycle unseen. */
class VicobaRuleChange extends Model
{
    protected $fillable = ['institution_id', 'group_id', 'changes', 'cycle_number', 'changed_by', 'agreed_by'];

    protected $casts = ['changes' => 'array'];

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agreed_by');
    }
}
