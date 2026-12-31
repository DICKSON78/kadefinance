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

    /** Taken when a savings account opens. */
    public const ACTIVATION = 'activation';

    /** Taken with every withdrawal. */
    public const WITHDRAWAL = 'withdrawal';

    public const WEEKLY = 'weekly';

    public const MONTHLY = 'monthly';

    public const YEARLY = 'yearly';

    /** Once taken every month from an account that nobody uses. The law forbids it now, so it can no longer be chosen and never comes round. */
    public const DORMANT = 'dormant';

    /** Every month from an account below zero. */
    public const OVERDRAWN = 'overdrawn';

    public const WHEN = [
        self::AT_PAYOUT => 'When a loan is paid out', self::ON_REQUEST => 'When staff add it', self::ACTIVATION => 'When the account opens', self::WITHDRAWAL => 'With every withdrawal',
        self::WEEKLY => 'Every week', self::MONTHLY => 'Every month', self::YEARLY => 'Every year', self::OVERDRAWN => 'Every month while the account is below zero',
    ];

    /** The ones that come round by themselves. */
    public const REPEATS = [self::WEEKLY, self::MONTHLY, self::YEARLY, self::OVERDRAWN];

    protected $fillable = [
        'name', 'code', 'charge_type', 'amount', 'percentage',
        'collection_type', 'payment_mode', 'income_account_id', 'receivable_account_id',
        'is_penalty', 'is_active', 'module', 'product_id', 'savings_product_id', 'due_day', 'due_month', 'description', 'starts_on', 'next_amount', 'next_percentage', 'next_from',
        'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = ['is_penalty' => 'boolean', 'is_active' => 'boolean', 'starts_on' => 'date', 'next_from' => 'date'];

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
     * Active charges for loans or savings accounts, of one product or of all.
     *
     * @param  Builder<Charge>  $query
     */
    public function scopeUsableOn(Builder $query, string $module, string $collection, ?int $productId = null): void
    {
        $query->where('is_active', true)->where('collection_type', $collection)->whereIn('module', [$module, 'both'])
            ->when($module === 'savings', fn (Builder $query) => $query->where(fn (Builder $begun) => $begun->whereNull('starts_on')->orWhereDate('starts_on', '<=', today())))
            ->where(fn (Builder $either) => $either->whereNull($module === 'savings' ? 'savings_product_id' : 'product_id')->when($productId, fn (Builder $query) => $query->orWhere($module === 'savings' ? 'savings_product_id' : 'product_id', $productId)));
    }
}
