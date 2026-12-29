<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/** A family of loan products, such as farming or housing, to see the portfolio by. */
class LoanCategory extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function products(): HasMany
    {
        return $this->hasMany(LoanProduct::class);
    }

    public function loans(): HasManyThrough
    {
        return $this->hasManyThrough(Loan::class, LoanProduct::class, 'loan_category_id', 'product_id');
    }
}
