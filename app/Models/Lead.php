<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Somebody who may borrow. They become a client, and then a borrower. */
class Lead extends Model
{
    public const STATUSES = ['New' => 'New', 'Talking' => 'Talking', 'Applied' => 'Applied', 'Lost' => 'Lost'];

    public const SOURCES = ['Office' => 'Came to the office', 'Call' => 'Called us', 'Visit' => 'Met in the field', 'Agent' => 'Brought by somebody', 'Web' => 'Our web form', 'Portal' => 'Client page', 'Other' => 'Other'];

    protected $guarded = ['id'];

    protected $casts = ['stage_since' => 'datetime', 'follow_up_on' => 'date', 'amount' => 'float'];

    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->first_name.' '.$this->last_name));
    }

    /** @param  Builder<Lead>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', ['New', 'Talking']);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['New', 'Talking'], true);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(LeadStage::class, 'lead_stage_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(CrmTask::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(LoanProduct::class);
    }

    public function originator(): BelongsTo
    {
        return $this->belongsTo(Originator::class);
    }

    public function officer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(LeadNote::class)->latest('id');
    }

    /** @return Collection<int, Client> People on file with the same phone, so nobody is registered twice. */
    public function known(): Collection
    {
        return Client::withPhone($this->phone)->take(5);
    }
}
