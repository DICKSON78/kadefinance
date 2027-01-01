<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How a paper stood at one moment. */
class OfficePaperVersion extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['settings' => 'array'];

    /** @return BelongsTo<OfficePaper, $this> */
    public function paper(): BelongsTo
    {
        return $this->belongsTo(OfficePaper::class, 'office_paper_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
