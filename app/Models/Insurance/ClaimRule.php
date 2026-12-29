<?php

namespace App\Models\Insurance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A question the company wants asked about every claim, or every claim of one product. */
class ClaimRule extends Model
{
    /** The approver has to answer in writing. */
    public const FLAG = 'flag';

    /** The claim cannot be approved while this is so. */
    public const STOP = 'stop';

    /** What can be checked: how it reads, what the number means, and what is usual. */
    public const CHECKS = [
        'early' => ['label' => 'The loss came soon after the policy started', 'value' => 'Days after the start', 'usual' => 30],
        'late_report' => ['label' => 'The loss was reported late', 'value' => 'Days allowed to report', 'usual' => 7],
        'premium_unpaid' => ['label' => 'Premium was unpaid on the day of the loss', 'value' => null, 'usual' => null],
        'amount' => ['label' => 'The claim is large', 'value' => 'From TZS', 'usual' => 10000000],
        'share_insured' => ['label' => 'The claim takes most of the sum insured', 'value' => 'From % of the sum insured', 'usual' => 90],
        'repeat' => ['label' => 'The customer has claimed before in the last 12 months', 'value' => 'Other claims, from', 'usual' => 2],
        'twin' => ['label' => 'There is another claim on this policy for about the same day', 'value' => 'Days apart, up to', 'usual' => 3],
        'documents' => ['label' => 'Few documents are attached', 'value' => 'Documents needed', 'usual' => 2],
    ];

    protected $table = 'ins_claim_rules';

    protected $guarded = ['id'];

    protected $casts = ['value' => 'decimal:2', 'is_active' => 'boolean'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
