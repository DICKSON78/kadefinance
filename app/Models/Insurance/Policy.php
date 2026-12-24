<?php

namespace App\Models\Insurance;

use App\Models\Branch;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A cover from its quotation to its end. Money is never edited here: it moves through transactions and receipts. */
class Policy extends Model
{
    /** Stages where nothing has been charged yet. */
    public const QUOTES = ['Quotation', 'Referred', 'Approved', 'Declined'];

    public const DOCUMENTS = ['Proposal form', 'Valuation report', 'Registration card', 'Survey report', 'Medical report', 'Photo', 'Other'];

    protected $table = 'ins_policies';

    protected $guarded = ['id'];

    protected $casts = [
        'starts_on' => 'date', 'ends_on' => 'date', 'cancelled_on' => 'date', 'decided_at' => 'datetime', 'issued_at' => 'datetime',
        'sum_insured' => 'decimal:2', 'premium' => 'decimal:2', 'stamp_duty' => 'decimal:2',
        'commission_rate' => 'decimal:4', 'vat_rate' => 'decimal:4', 'levy_rate' => 'decimal:4',
        'fac_rate' => 'decimal:4', 'fac_commission_rate' => 'decimal:4', 'referral' => 'array',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function intermediary(): BelongsTo
    {
        return $this->belongsTo(Intermediary::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function facReinsurer(): BelongsTo
    {
        return $this->belongsTo(Reinsurer::class, 'fac_reinsurer_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function renewedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renewed_from_id');
    }

    /** The renewal that is still alive, if any. */
    public function renewal(): HasOne
    {
        return $this->hasOne(self::class, 'renewed_from_id')->whereNot('status', 'Declined')->latestOfMany();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PolicyItem::class);
    }

    public function beneficiaries(): HasMany
    {
        return $this->hasMany(Beneficiary::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function instalmentPlan(): HasMany
    {
        return $this->hasMany(Instalment::class)->orderBy('due_on')->orderBy('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest();
    }

    /** Cover that runs on a day. */
    public function scopeInForce(Builder $query, ?string $date = null): Builder
    {
        $date ??= today()->toDateString();

        return $query->where('status', 'Active')->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date);
    }

    public function isQuote(): bool
    {
        return in_array($this->status, self::QUOTES, true);
    }

    public function number(): string
    {
        return $this->policy_no ?? $this->quote_no;
    }

    /** The status as people read it: an active policy past its last day has expired. */
    public function stage(): string
    {
        return match (true) {
            $this->status !== 'Active' => $this->status,
            $this->ends_on->lt(today()) => 'Expired',
            $this->starts_on->gt(today()) => 'Not started',
            default => 'In force',
        };
    }

    public function tone(): string
    {
        return match ($this->stage()) {
            'In force', 'Approved' => 'green',
            'Quotation', 'Not started' => 'blue',
            'Referred' => 'amber',
            'Declined', 'Cancelled' => 'red',
            default => 'gray',
        };
    }

    public function billed(): float
    {
        return round((float) $this->transactions->sum('total'), 2);
    }

    public function received(): float
    {
        return round((float) $this->receipts->whereNull('reversed_at')->sum(fn (Receipt $receipt) => $receipt->signedAmount()), 2);
    }

    /** What the insured still owes; below zero, what the company owes back. */
    public function balance(): float
    {
        return round($this->billed() - $this->received(), 2);
    }

    /** Premium that should have been paid by a day and was not. */
    public function overdueOn(string $date): float
    {
        $due = (float) $this->instalmentPlan->filter(fn (Instalment $row) => $row->due_on->toDateString() <= $date)->sum('amount');
        $paid = (float) $this->receipts->whereNull('reversed_at')->filter(fn (Receipt $row) => $row->received_on->toDateString() <= $date)
            ->sum(fn (Receipt $receipt) => $receipt->signedAmount());

        return round(max(0, $due - $paid), 2);
    }

    public function coversDate(string $date): bool
    {
        return in_array($this->status, ['Active', 'Cancelled'], true)
            && $this->starts_on->toDateString() <= $date && $this->ends_on->toDateString() >= $date
            && ($this->cancelled_on === null || $this->cancelled_on->toDateString() > $date);
    }
}
