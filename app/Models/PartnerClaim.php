<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Loss cover asked of a partner for one bad loan: held first, then used for the loss or given back. */
class PartnerClaim extends Model
{
    public const HELD = 'Held';

    public const USED = 'Used';

    public const RETURNED = 'Returned';

    protected $guarded = ['id'];

    protected $casts = ['claimed_on' => 'date', 'ended_on' => 'date', 'amount' => 'float'];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(FundingPartner::class, 'funding_partner_id');
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
