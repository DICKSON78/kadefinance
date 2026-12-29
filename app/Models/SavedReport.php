<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A report that somebody put together: what to look at, which columns, which rows. */
class SavedReport extends Model
{
    protected $fillable = ['institution_id', 'name', 'description', 'source', 'columns', 'filters', 'group_by', 'sort_by', 'sort_down', 'for_all', 'created_by'];

    protected $casts = ['columns' => 'array', 'filters' => 'array', 'group_by' => 'array', 'sort_down' => 'boolean', 'for_all' => 'boolean'];

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
