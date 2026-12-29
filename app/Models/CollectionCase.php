<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The work on one late loan, from the first missed day until it is paid or given up. */
class CollectionCase extends Model
{
    public const STATUSES = [
        'Open' => ['New', 'gray'], 'In_Progress' => ['In progress', 'blue'], 'Promised' => ['Promised to pay', 'amber'], 'Broken' => ['Promise broken', 'red'],
        'Hardship' => ['In hardship', 'purple'], 'Resolved' => ['Paid up', 'green'], 'Closed' => ['Closed', 'gray'],
    ];

    protected $fillable = [
        'institution_id', 'loan_id', 'status', 'class', 'days_late', 'amount_late', 'assigned_to', 'next_action_on', 'opened_on', 'closed_on', 'close_reason',
    ];

    protected $casts = ['next_action_on' => 'date', 'opened_on' => 'date', 'closed_on' => 'date', 'amount_late' => 'float'];

    /** @param  Builder<CollectionCase>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('closed_on');
    }

    /** @return BelongsTo<Loan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<Collection, $this> Calls, visits and promises, latest first. */
    public function followUps(): HasMany
    {
        return $this->hasMany(Collection::class)->latest('last_action_date')->latest('id');
    }

    /** @return HasMany<CollectionCaseEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(CollectionCaseEvent::class)->latest('id');
    }

    public function note(string $event, ?string $note = null, ?int $ruleId = null, ?int $userId = null): CollectionCaseEvent
    {
        return $this->events()->create(['event' => $event, 'note' => $note, 'days_late' => $this->days_late, 'dunning_rule_id' => $ruleId, 'user_id' => $userId]);
    }
}
