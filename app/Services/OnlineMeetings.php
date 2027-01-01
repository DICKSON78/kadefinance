<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\OnlineMeeting;
use App\Models\OnlineMeetingPerson;
use App\Models\OnlineMeetingTask;
use App\Models\User;
use App\Models\VicobaMember;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Plans, starts and ends the video meetings of an institution. What is not allowed is a \DomainException. */
class OnlineMeetings
{
    public function __construct(private readonly MeetingRoom $room, private readonly Alerts $alerts) {}

    /**
     * @param  array<string, mixed>  $about  title, agenda, starts_at, minutes_long, repeats, group_id
     * @param  list<int>  $staff
     */
    public function plan(int $institutionId, User $host, array $about, array $staff = []): OnlineMeeting
    {
        return DB::transaction(function () use ($institutionId, $host, $about, $staff): OnlineMeeting {
            $meeting = OnlineMeeting::create([...$about, 'institution_id' => $institutionId, 'host_id' => $host->id, 'number' => $this->nextNumber($institutionId)]);
            $this->ask($meeting, [$host->id, ...$staff]);
            $this->askGroup($meeting);
            AuditLog::record('CREATE', $meeting, $meeting->number, 'Planned the online meeting '.$meeting->title.' of '.$meeting->starts_at->format('d M Y H:i'));

            return $meeting;
        });
    }

    /**
     * Writes down a meeting that was held face to face: nobody is called to it any more.
     *
     * @param  array<string, mixed>  $about  title, place, agenda, starts_at, minutes_long, minutes
     * @param  list<int>  $staff  who was there
     * @param  list<string>  $others  names of those without an account
     */
    public function keep(int $institutionId, User $host, array $about, array $staff, array $others): OnlineMeeting
    {
        return DB::transaction(function () use ($institutionId, $host, $about, $staff, $others): OnlineMeeting {
            $begins = CarbonImmutable::parse($about['starts_at']);
            $meeting = OnlineMeeting::create([...$about, 'institution_id' => $institutionId, 'host_id' => $host->id, 'number' => $this->nextNumber($institutionId), 'status' => 'Ended', 'started_at' => $begins, 'ended_at' => $begins->addMinutes($about['minutes_long'])]);
            $came = ['institution_id' => $institutionId, 'online_meeting_id' => $meeting->id, 'by_hand' => true, 'joined_at' => $begins];
            OnlineMeetingPerson::create([...$came, 'user_id' => $host->id, 'name' => $host->name]);
            User::where('institution_id', $institutionId)->whereIn('id', $staff)->whereKeyNot($host->id)->get()->each(fn (User $user) => OnlineMeetingPerson::create([...$came, 'user_id' => $user->id, 'name' => $user->name]));
            foreach ($others as $name) {
                OnlineMeetingPerson::create([...$came, 'name' => $name]);
            }
            AuditLog::record('CREATE', $meeting, $meeting->number, 'Wrote down the meeting '.$meeting->title.' held on '.$begins->format('d M Y H:i').' at '.$meeting->place);

            return $meeting;
        });
    }

    public function clearMinutes(OnlineMeeting $meeting, string $reason): void
    {
        DB::transaction(function () use ($meeting, $reason) {
            AuditLog::record('UPDATE', $meeting, $meeting->number, "Deleted the minutes of {$meeting->title}: {$reason}", ['minutes' => $meeting->minutes], ['minutes' => null]);
            $meeting->update(['minutes' => null]);
        });
    }

    /** The record goes with its people, follow-ups and papers; signed minutes have to be taken off first. */
    public function delete(OnlineMeeting $meeting, string $reason): void
    {
        DB::transaction(function () use ($meeting, $reason) {
            $meeting = OnlineMeeting::whereKey($meeting->id)->lockForUpdate()->firstOrFail();
            if (! $meeting->isRecord()) {
                throw new \DomainException('Only a meeting that is over can be deleted. Cancel this one instead.');
            }
            if ($meeting->isSigned()) {
                throw new \DomainException('Signed minutes are kept with this meeting. Its host removes them first, and then the record can be deleted.');
            }
            AuditLog::record('DELETE', $meeting, $meeting->number, "Deleted the record of {$meeting->title}: {$reason}", [
                ...$meeting->only(['title', 'place', 'agenda', 'status', 'minutes']), 'starts_at' => $meeting->starts_at->format('Y-m-d H:i'), 'people' => $meeting->people->pluck('name')->implode(', '),
                'follow_ups' => $meeting->tasks->map(fn (OnlineMeetingTask $task): string => trim($task->what.', '.$task->who, ', '))->implode('; '), 'papers' => $meeting->documents->pluck('name')->implode(', '),
            ]);
            $meeting->documents->each->delete();
            $meeting->delete();
        });
    }

    /** Under a lock, so that two meetings never get the same number, nor one that was deleted. */
    private function nextNumber(int $institutionId): string
    {
        Institution::whereKey($institutionId)->lockForUpdate()->first();
        $year = CarbonImmutable::now()->format('Y');
        $last = (int) Str::afterLast((string) OnlineMeeting::withoutGlobalScopes()->where('institution_id', $institutionId)->where('number', 'like', "MT-{$year}-%")->orderByDesc('id')->value('number'), '-');

        $gone = (int) Str::afterLast((string) AuditLog::where('institution_id', $institutionId)->where('entity_type', 'OnlineMeeting')->where('action', 'DELETE')->where('entity_code', 'like', "MT-{$year}-%")->max('entity_code'), '-');

        return sprintf('MT-%s-%04d', $year, max($last, $gone) + 1);
    }

    /**
     * Asks colleagues, and nobody else. They hear of it behind the bell at once.
     *
     * @param  list<int>  $staff
     */
    public function ask(OnlineMeeting $meeting, array $staff): void
    {
        $this->mustBeOpen($meeting);
        $known = $meeting->people()->pluck('user_id')->filter()->all();
        $new = User::where('institution_id', $meeting->institution_id)->where('is_active', true)->whereIn('id', $staff)->whereNotIn('id', $known)->get();
        // The platform owner may hold a meeting inside an institution without being one of its staff.
        $new = $new->merge(User::whereKey($meeting->host_id)->whereNotIn('id', [...$known, ...$new->modelKeys()])->get());

        foreach ($new as $user) {
            OnlineMeetingPerson::create(['institution_id' => $meeting->institution_id, 'online_meeting_id' => $meeting->id, 'user_id' => $user->id, 'name' => $user->name]);
        }
        $this->alerts->meetingAsked($meeting, $new->toBase());
    }

    /** The members of the savings group the meeting is of. They come in through the page of clients. */
    public function askGroup(OnlineMeeting $meeting): void
    {
        if (! $meeting->group_id) {
            return;
        }
        $known = $meeting->people()->pluck('client_id')->filter()->all();
        VicobaMember::where('group_id', $meeting->group_id)->where('is_active', true)->whereNotIn('client_id', $known)->with('client')->get()->filter(fn (VicobaMember $member) => $member->client !== null)->each(
            fn (VicobaMember $member) => OnlineMeetingPerson::create(['institution_id' => $meeting->institution_id, 'online_meeting_id' => $meeting->id, 'client_id' => $member->client_id, 'name' => $member->client->full_name]));
    }

    /** @param  array<string, mixed>  $about */
    public function change(OnlineMeeting $meeting, array $about): void
    {
        if ($meeting->status !== 'Planned') {
            throw new \DomainException('Only a meeting that did not start can be changed.');
        }
        $meeting->update($about);
        if ($meeting->wasChanged('starts_at')) {
            $meeting->update(['reminded_at' => null]);
            OnlineMeetingPerson::where('online_meeting_id', $meeting->id)->where(fn (Builder $query) => $query->whereNull('user_id')->orWhere('user_id', '!=', $meeting->host_id))->update(['answer' => null]);
            $this->alerts->meetingMoved($meeting);
        }
    }

    public function start(OnlineMeeting $meeting): void
    {
        $this->mustBeOpen($meeting);
        if ($meeting->status === 'Live') {
            return;
        }
        $meeting->update(['status' => 'Live', 'started_at' => now()]);
        $this->alerts->meetingStarted($meeting);
    }

    /** Ends it for everybody, and plans the next one when it repeats. */
    public function end(OnlineMeeting $meeting): ?OnlineMeeting
    {
        if ($meeting->status !== 'Live') {
            throw new \DomainException('This meeting is not running.');
        }

        return DB::transaction(function () use ($meeting): ?OnlineMeeting {
            $meeting->update(['status' => 'Ended', 'ended_at' => now()]);
            $this->room->empty($meeting);
            AuditLog::record('UPDATE', $meeting, $meeting->number, 'Ended the online meeting '.$meeting->title.'; '.$meeting->people()->whereNotNull('joined_at')->count().' came');
            if (! $meeting->repeats || ! $meeting->host) {
                return null;
            }

            $next = CarbonImmutable::parse($meeting->starts_at);
            do {
                $next = $meeting->repeats === 'week' ? $next->addWeek() : $next->addMonthNoOverflow();
            } while ($next->isPast());

            return $this->plan($meeting->institution_id, $meeting->host, ['title' => $meeting->title, 'agenda' => $meeting->agenda, 'starts_at' => $next, 'minutes_long' => $meeting->minutes_long, 'repeats' => $meeting->repeats, 'group_id' => $meeting->group_id],
                $meeting->people()->pluck('user_id')->filter()->values()->all());
        });
    }

    public function cancel(OnlineMeeting $meeting, string $reason): void
    {
        if ($meeting->status !== 'Planned') {
            throw new \DomainException('Only a meeting that did not start can be cancelled.');
        }
        $meeting->update(['status' => 'Cancelled', 'cancel_reason' => $reason]);
        AuditLog::record('UPDATE', $meeting, $meeting->number, 'Cancelled the online meeting '.$meeting->title.': '.$reason);
        $this->alerts->meetingOff($meeting);
    }

    /** Colleagues hear a quarter of an hour before. */
    public function remind(): int
    {
        $soon = OnlineMeeting::withoutGlobalScopes()->where('status', 'Planned')->whereNull('reminded_at')->whereBetween('starts_at', [now(), now()->addMinutes(15)])->get();
        $soon->each(function (OnlineMeeting $meeting): void {
            $meeting->update(['reminded_at' => now()]);
            $this->alerts->meetingSoon($meeting);
        });

        return $soon->count();
    }

    /** Closes a meeting whose host forgot to: nobody was inside for half an hour. */
    public function closeForgotten(): int
    {
        $left = OnlineMeeting::withoutGlobalScopes()->where('status', 'Live')->where('started_at', '<', now()->subMinutes(30))
            ->whereDoesntHave('people', fn (Builder $query) => $query->withoutGlobalScopes()->where('seen_at', '>=', now()->subMinutes(30)))->get();
        $left->each(fn (OnlineMeeting $meeting) => Tenant::runAs($meeting->institution_id, fn () => $this->end($meeting)));

        return $left->count();
    }

    /** @return Collection<int, User> Those of the institution who can be asked. */
    public function staff(int $institutionId): Collection
    {
        return User::where('institution_id', $institutionId)->where('is_active', true)->orderBy('name')->get()->toBase();
    }

    private function mustBeOpen(OnlineMeeting $meeting): void
    {
        if (! $meeting->isOpen()) {
            throw new \DomainException('This meeting is over.');
        }
    }
}
