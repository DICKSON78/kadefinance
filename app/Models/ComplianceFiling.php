<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing that was sent to an authority, or a sign that was looked at and found to be fine. */
class ComplianceFiling extends Model
{
    public const CASH = 'Cash';

    public const TRANSFER = 'Transfer';

    public const COMPLAINTS = 'Complaints';

    public const CLEARED = 'Cleared';

    /** The monthly file of the credit bureau. */
    public const BUREAU = 'Bureau';

    protected $fillable = ['institution_id', 'kind', 'about', 'sent_on', 'reference', 'created_by'];

    protected $casts = ['sent_on' => 'date'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
