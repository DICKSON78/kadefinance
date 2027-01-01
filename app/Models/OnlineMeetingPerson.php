<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A colleague asked to a video meeting. The name stays when the account goes. */
class OnlineMeetingPerson extends Model
{
    protected $table = 'online_meeting_people';

    protected $fillable = ['institution_id', 'online_meeting_id', 'user_id', 'client_id', 'name', 'answer', 'joined_at', 'seen_at', 'seat', 'writes', 'by_hand'];

    protected $hidden = ['seat'];

    protected $casts = ['joined_at' => 'datetime', 'seen_at' => 'datetime', 'writes' => 'boolean', 'by_hand' => 'boolean'];

    /** @return BelongsTo<OnlineMeeting, $this> */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(OnlineMeeting::class, 'online_meeting_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** Places of a client at meetings of the savings groups they are in now. Who left a group is no longer asked. */
    public function scopeForClient(Builder $query, Client $client): void
    {
        $query->where('client_id', $client->id)->whereHas('meeting', fn (Builder $query) => $query->whereIn('group_id', VicobaMember::where('client_id', $client->id)->where('is_active', true)->select('group_id')));
    }

    public function behind(): User|Client|null
    {
        return $this->user ?? $this->client;
    }

    /** The page of the room speaks every few seconds; a phone that slept a moment keeps the seat. */
    public function isInRoom(): bool
    {
        return $this->seat !== null && $this->seen_at !== null && $this->seen_at->gt(now()->subSeconds(45));
    }
}
