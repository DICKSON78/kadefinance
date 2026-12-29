<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A form that an institution adds to its own records. */
class ExtraForm extends Model
{
    /** Kind of record => its name and model. */
    public const KINDS = ['client' => ['Clients', Client::class], 'loan' => ['Loans', Loan::class], 'savings' => ['Savings accounts', SavingsAccount::class], 'group' => ['Groups', Group::class], 'center' => ['Centers', Center::class], 'branch' => ['Branches', Branch::class]];

    /** The step that cannot be taken before the form is filled in. */
    public const STEPS = ['loan.apply' => 'Before a loan application is saved', 'loan.approve' => 'Before a loan is approved', 'loan.disburse' => 'Before a loan is paid out'];

    protected $fillable = ['institution_id', 'name', 'kind', 'many', 'needed_at', 'loan_product_id', 'is_active'];

    protected $casts = ['many' => 'boolean', 'is_active' => 'boolean'];

    /** @return HasMany<ExtraField, $this> */
    public function fields(): HasMany
    {
        return $this->hasMany(ExtraField::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<ExtraRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(ExtraRow::class);
    }

    /** @return BelongsTo<LoanProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(LoanProduct::class, 'loan_product_id');
    }
}
