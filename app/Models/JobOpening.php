<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A place of work that is to be filled. */
class JobOpening extends Model
{
    protected $fillable = ['institution_id', 'branch_id', 'title', 'department', 'places', 'closes_on', 'description', 'status', 'created_by'];

    protected $casts = ['closes_on' => 'date', 'places' => 'integer'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function applicants(): HasMany
    {
        return $this->hasMany(JobApplicant::class);
    }
}
