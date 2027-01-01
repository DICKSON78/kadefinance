<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What the person for internal control looked at and found: regulation 26 of GN 678 of 2019. */
class VicobaControlReport extends Model
{
    protected $fillable = ['institution_id', 'group_id', 'report_no', 'from_day', 'to_day', 'controller_name', 'checks', 'figures', 'findings', 'advice', 'presented_on', 'settled_on', 'created_by'];

    protected $casts = ['from_day' => 'date', 'to_day' => 'date', 'checks' => 'array', 'figures' => 'array', 'presented_on' => 'date', 'settled_on' => 'date'];

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
