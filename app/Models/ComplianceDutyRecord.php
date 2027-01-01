<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** One time a duty was done: when, who took part, and the paper that proves it. */
class ComplianceDutyRecord extends Model
{
    protected $fillable = ['institution_id', 'compliance_duty_id', 'done_on', 'note', 'people', 'created_by'];

    protected $casts = ['done_on' => 'date', 'people' => 'array'];

    public function duty(): BelongsTo
    {
        return $this->belongsTo(ComplianceDuty::class, 'compliance_duty_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
