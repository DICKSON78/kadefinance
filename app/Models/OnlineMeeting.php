<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A video meeting of the staff of an institution. Only its host and the colleagues who were asked see it. */
class OnlineMeeting extends Model
{
    public const LENGTHS = [15 => '15 minutes', 30 => '30 minutes', 45 => '45 minutes', 60 => '1 hour', 90 => '1 hour 30 minutes', 120 => '2 hours', 180 => '3 hours'];

    public const REPEATS = ['week' => 'Every week', 'month' => 'Every month'];

    /** What is kept with a meeting. */
    public const PAPERS = ['Signed minutes', 'List of who came', 'What was shown', 'Photo', 'Other'];

    protected $fillable = ['institution_id', 'group_id', 'number', 'title', 'place', 'agenda', 'starts_at', 'minutes_long', 'repeats', 'status', 'host_id', 'minutes', 'started_at', 'ended_at', 'reminded_at', 'cancel_reason', 'told_at'];

    protected $attributes = ['status' => 'Planned', 'minutes_long' => 60];

    protected $casts = ['starts_at' => 'datetime', 'started_at' => 'datetime', 'ended_at' => 'datetime', 'reminded_at' => 'datetime', 'told_at' => 'datetime', 'minutes_long' => 'integer'];

    /** @return BelongsTo<User, $this> */
    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    /** @return BelongsTo<Institution, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** Whoever the host gave the pen to, or the host. One at a time, so that nobody writes over another. */
    public function writer(): ?OnlineMeetingPerson
    {
        return $this->people()->where('writes', true)->first() ?? $this->people()->where('user_id', $this->host_id)->first();
    }

    public function mayWrite(?OnlineMeetingPerson $person): bool
    {
        return $person !== null && $this->status !== 'Cancelled' && ($this->writer()?->is($person) || ($this->status !== 'Live' && $person->user_id !== null && $person->user_id === $this->host_id));
    }

    /** @return HasMany<OnlineMeetingPerson, $this> */
    public function people(): HasMany
    {
        return $this->hasMany(OnlineMeetingPerson::class)->orderBy('name');
    }

    /** @return HasMany<OnlineMeetingTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(OnlineMeetingTask::class)->orderBy('id');
    }

    /** @param  Builder<self>  $query */
    public function scopeOf(Builder $query, User $user): void
    {
        $query->where(fn (Builder $query) => $query->where('host_id', $user->id)->orWhereHas('people', fn (Builder $query) => $query->where('user_id', $user->id)));
    }

    /** Signed minutes, lists of who came, and what was shown. @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest('id');
    }

    /** Those who were asked; and when it is over, whoever looks after the records of all meetings. */
    public function mayRead(User $user): bool
    {
        return $this->people()->where('user_id', $user->id)->exists() || ($this->isRecord() && $user->can('meetings.records'));
    }

    /** Over, called off, or its time went by: it is in the records and no longer among what is to come. */
    public function isRecord(): bool
    {
        return ! $this->isOpen() || $this->wasMissed();
    }

    /** Minutes of a meeting that was held: whoever wrote them, its host, and a director. */
    public function mayCorrect(User $user): bool
    {
        return $this->status === 'Ended' && ($this->mayDelete($user) || $this->people->contains(fn (OnlineMeetingPerson $person): bool => $person->writes && $person->user_id === $user->id));
    }

    /** The whole record: its host, and a director. */
    public function mayDelete(User $user): bool
    {
        return $this->isRecord() && ($this->host_id === $user->id || $user->can('meetings.correct'));
    }

    /** A signed paper is proof, so the record stays as long as it is there. */
    public function isSigned(): bool
    {
        return $this->documents->contains('type', self::PAPERS[0]);
    }

    /** @param  Builder<self>  $query Records this person may read. */
    public function scopeReadBy(Builder $query, User $user): void
    {
        if (! $user->can('meetings.records')) {
            $query->whereHas('people', fn (Builder $people) => $people->where('user_id', $user->id));
        }
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['Planned', 'Live'], true);
    }

    public function endsAt(): CarbonInterface
    {
        return $this->starts_at->copy()->addMinutes($this->minutes_long);
    }

    /** Planned, but the time went by and nobody started it. */
    public function wasMissed(): bool
    {
        return $this->status === 'Planned' && $this->endsAt()->isPast();
    }
}
