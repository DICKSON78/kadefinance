<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A part of the office: who works in it, and who heads it. */
class Department extends Model
{
    /** Names that are offered when an institution has none yet. */
    public const USUAL = ['Administration', 'Finance', 'Credit', 'Operations', 'Human Resources', 'ICT', 'Internal Audit', 'Marketing'];

    protected $fillable = ['institution_id', 'name', 'about', 'head_id'];

    /** @return BelongsTo<User, $this> */
    public function head(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->orderBy('name');
    }
}
