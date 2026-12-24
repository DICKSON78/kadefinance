<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Charge extends Model
{
    use HasFactory;

    /** Taken from every new loan when it is paid out. */
    public const AT_PAYOUT = 'disbursement';

    /** Taken when staff add it to a loan or a savings account. */
    public const ON_REQUEST = 'on_request';

    protected $fillable = [
        'name', 'code', 'charge_type', 'amount', 'percentage',
        'collection_type', 'payment_mode', 'income_account_id', 'receivable_account_id',
        'is_penalty', 'is_active', 'module', 'product_id', 'description',
        'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = ['is_penalty' => 'boolean', 'is_active' => 'boolean'];

    public function applications()
    {
        return $this->hasMany(ChargeApplication::class);
    }

    /** The charge in whole shillings; a percentage is taken of the given base. */
    public function amountOn(float $base): float
    {
        return round($this->charge_type === 'percentage' ? $base * $this->percentage / 100 : (float) $this->amount);
    }

    /**
     * Active charges for loans (of one product) or savings accounts.
     *
     * @param  Builder<Charge>  $query
     */
    public function scopeUsableOn(Builder $query, string $module, string $collection, ?int $productId = null): void
    {
        $query->where('is_active', true)->where('collection_type', $collection)->whereIn('module', [$module, 'both'])
            ->where(fn (Builder $either) => $either->whereNull('product_id')->when($productId, fn (Builder $query) => $query->orWhere('product_id', $productId)));
    }
}
