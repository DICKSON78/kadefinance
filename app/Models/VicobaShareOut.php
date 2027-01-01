<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The end of a cycle: what each member was paid. */
class VicobaShareOut extends Model
{
    protected $fillable = ['institution_id', 'group_id', 'share_out_no', 'cycle_number', 'shared_on', 'shares', 'used_for_debts', 'profit', 'paid', 'created_by', 'social_paid'];

    protected $casts = ['shared_on' => 'date', 'shares' => 'decimal:2', 'used_for_debts' => 'decimal:2', 'profit' => 'decimal:2', 'paid' => 'decimal:2', 'social_paid' => 'decimal:2'];

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id');
    }

    /** @return HasMany<VicobaShareOutLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(VicobaShareOutLine::class, 'share_out_id');
    }
}
