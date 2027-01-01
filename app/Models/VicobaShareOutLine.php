<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One member in a share-out. */
class VicobaShareOutLine extends Model
{
    protected $fillable = ['share_out_id', 'member_id', 'member_name', 'shares', 'used_for_debts', 'profit', 'paid', 'social'];

    protected $casts = ['shares' => 'decimal:2', 'used_for_debts' => 'decimal:2', 'profit' => 'decimal:2', 'paid' => 'decimal:2', 'social' => 'decimal:2'];

    public $timestamps = false;

    /** @return BelongsTo<VicobaMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(VicobaMember::class, 'member_id');
    }

    /** @return BelongsTo<VicobaShareOut, $this> */
    public function shareOut(): BelongsTo
    {
        return $this->belongsTo(VicobaShareOut::class, 'share_out_id');
    }
}
