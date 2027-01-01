<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\OnlineMeeting;
use App\Models\OnlineMeetingPerson;
use App\Models\OnlineMeetingTask;
use App\Support\Person;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The room of a video meeting. Picture and sound go straight between the browsers of those inside, locked on the way; this
 * only says who is inside and hands each one the letters with which two browsers find each other. Nothing said or shown
 * passes here, and no company outside is paid.
 */
class MeetingRoom
{
    /** Every browser sends to every other, so a room has an end. */
    public const SEATS = 30;

    /** With more than this inside, cameras rest and the sound goes on. */
    public const WITH_PICTURE = 6;

    /** Gives a colleague a seat. A second window of the same colleague takes the seat of the first. */
    public function enter(OnlineMeeting $meeting, OnlineMeetingPerson $person): string
    {
        return DB::transaction(function () use ($meeting, $person): string {
            $locked = OnlineMeeting::whereKey($meeting->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'Live') {
                throw new \DomainException('This meeting is not running.');
            }
            if ($meeting->people()->whereKeyNot($person->id)->get()->filter->isInRoom()->count() >= self::SEATS) {
                throw new \DomainException('The room is full: '.self::SEATS.' people are inside.');
            }
            $seat = Str::lower(Str::random(20));
            $person->update(['seat' => $seat, 'joined_at' => $person->joined_at ?? now(), 'seen_at' => now()]);

            return $seat;
        });
    }

    /** What is written of the meeting, and a mark that changes with it. @return array{mark: string, minutes: string, tasks: list<array<string, ?string>>} */
    public function book(OnlineMeeting $meeting): array
    {
        $book = ['minutes' => (string) $meeting->minutes, 'tasks' => $meeting->tasks()->get()->map(fn (OnlineMeetingTask $task) => ['what' => $task->what, 'who' => $task->who, 'due' => $task->due_on?->format('d/m/Y')])->all()];

        return ['mark' => md5((string) json_encode($book)), ...$book];
    }

    public function write(OnlineMeeting $meeting, ?string $minutes): void
    {
        $before = $meeting->minutes;
        $meeting->update(['minutes' => $minutes]);
        if ($meeting->status === 'Ended' && $meeting->wasChanged('minutes')) {
            AuditLog::record('UPDATE', $meeting, $meeting->number, 'Changed the minutes of '.$meeting->title, ['minutes' => $before], ['minutes' => $minutes]);
        }
    }

    public function leave(OnlineMeeting $meeting, OnlineMeetingPerson $person, string $seat): void
    {
        if ($person->seat === $seat) {
            $person->update(['seat' => null]);
            $this->letters($meeting)->where(fn ($query) => $query->where('to_seat', $seat)->orWhere('from_seat', $seat))->delete();
        }
    }

    /**
     * Takes the letters of this seat and hands over those that wait for it.
     *
     * @param  list<array{to: string, body: string}>  $letters
     * @param  string|null  $mark  of the book this browser shows; only a newer one is sent
     * @return array<string, mixed>
     */
    public function pulse(OnlineMeeting $meeting, OnlineMeetingPerson $person, array $letters, ?string $mark = null): array
    {
        if ($person->seen_at === null || $person->seen_at->lt(now()->subSeconds(8))) {
            $person->update(['seen_at' => now()]);
        }
        $inside = $meeting->people()->with(['user', 'client'])->get()->filter->isInRoom();
        $seats = $inside->pluck('seat')->all();
        foreach ($letters as $letter) {
            if ($letter['to'] !== $person->seat && in_array($letter['to'], $seats, true)) {
                DB::table('online_meeting_letters')->insert(['online_meeting_id' => $meeting->id, 'from_seat' => $person->seat, 'to_seat' => $letter['to'], 'body' => $letter['body'], 'created_at' => now()]);
            }
        }
        $mine = $this->letters($meeting)->where('to_seat', $person->seat)->orderBy('id')->get();
        $this->letters($meeting)->whereIn('id', $mine->pluck('id'))->delete();

        $book = $this->book($meeting);

        return [
            'here' => $inside->map(fn (OnlineMeetingPerson $one) => ['id' => $one->id, 'seat' => $one->seat, 'name' => $one->name, 'photo' => Person::photo($one->behind()), 'isHost' => $one->user_id === $meeting->host_id])->values()->all(),
            'letters' => $mine->map(fn (object $letter) => ['from' => $letter->from_seat, 'body' => $letter->body])->all(),
            'writer' => $meeting->writer()?->id,
            'book' => $book['mark'] === $mark ? null : $book,
        ];
    }

    public function empty(OnlineMeeting $meeting): void
    {
        $meeting->people()->update(['seat' => null]);
        $this->letters($meeting)->delete();
    }

    private function letters(OnlineMeeting $meeting): Builder
    {
        return DB::table('online_meeting_letters')->where('online_meeting_id', $meeting->id);
    }
}
