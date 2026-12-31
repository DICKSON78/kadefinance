<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;

class Collateral extends Model
{
    use HasFactory;

    protected $fillable = [
        'loan_id', 'collateral_type_id', 'description', 'value',
        'valuation_date', 'document_ref', 'status', 'released_at', 'sold_on',
        'security_id', 'quantity', 'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = [
        'valuation_date' => 'date',
        'released_at' => 'datetime',
        'sold_on' => 'date',
        'quantity' => 'float',
    ];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest('id');
    }

    /** Further loans of the same borrower that this item secures. */
    public function otherLoans(): BelongsToMany
    {
        return $this->belongsToMany(Loan::class, 'collateral_loans')->withTimestamps();
    }

    /** @return Collection<int, Loan> Every loan it secures. */
    public function securedLoans(): Collection
    {
        return collect([$this->loan])->filter()->concat($this->otherLoans)->unique('id')->values();
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(CollateralType::class, 'collateral_type_id');
    }

    public function security(): BelongsTo
    {
        return $this->belongsTo(Security::class);
    }

    /** What it is, and how many when it is counted. */
    public function label(): string
    {
        return ($this->quantity ? rtrim(rtrim(number_format($this->quantity, 4), '0'), '.').' of ' : '').$this->description;
    }

    public function valuations(): HasMany
    {
        return $this->hasMany(CollateralValuation::class);
    }
}
