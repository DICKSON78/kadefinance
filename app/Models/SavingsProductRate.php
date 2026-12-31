<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a savings product pays, and takes on overdrafts, from a day on. */
class SavingsProductRate extends Model
{
    protected $fillable = ['institution_id', 'savings_product_id', 'from_date', 'interest_rate', 'overdraft_rate', 'told', 'created_by'];

    protected $casts = ['from_date' => 'date'];

    /** @return BelongsTo<SavingsProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(SavingsProduct::class, 'savings_product_id');
    }
}
