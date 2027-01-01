<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tax kept back when somebody was paid. A reversal adds a second row below zero, so the months already filed stay as they were. */
class WithheldTax extends Model
{
    public const INCOME = 'withholding';

    public const VAT = 'withheld_vat';

    protected $guarded = ['id'];

    protected $casts = ['base' => 'float', 'rate' => 'float', 'amount' => 'float', 'withheld_on' => 'date'];

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<TaxPayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(TaxPayment::class, 'tax_payment_id');
    }

    /**
     * Rows whose payment was not taken back.
     *
     * @param  Builder<WithheldTax>  $query
     */
    public function scopeStanding(Builder $query): void
    {
        $query->where('withheld_taxes.amount', '>', 0)->whereNotExists(fn ($back) => $back->selectRaw('1')->from('withheld_taxes as back')->whereColumn('back.source', 'withheld_taxes.source')
            ->whereColumn('back.source_id', 'withheld_taxes.source_id')->whereColumn('back.tax', 'withheld_taxes.tax')->where('back.amount', '<', 0));
    }

    public function number(): string
    {
        return ($this->tax === self::VAT ? 'WVC-' : 'WHC-').$this->withheld_on->format('Y').'-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }
}
