<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money paid towards a fine. */
class VicobaFinePayment extends Model
{
    protected $fillable = ['fine_id', 'meeting_id', 'amount', 'paid_on', 'ledger_id'];

    protected $casts = ['amount' => 'decimal:2', 'paid_on' => 'date'];

    /** @return BelongsTo<VicobaFine, $this> */
    public function fine(): BelongsTo
    {
        return $this->belongsTo(VicobaFine::class, 'fine_id');
    }
}
