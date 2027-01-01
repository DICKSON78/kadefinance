<?php

namespace App\Http\Controllers\Concerns;

use App\Models\OnlineMeeting;
use App\Models\OnlineMeetingPerson;
use App\Services\MeetingRoom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What the open room asks the server, the same for staff and for members of a savings group. Who may ask is settled before. */
trait AnswersMeetingRoom
{
    private function enterRoom(OnlineMeeting $meeting, OnlineMeetingPerson $me): JsonResponse
    {
        return response()->json(['seat' => app(MeetingRoom::class)->enter($meeting, $me)]);
    }

    /** Every few seconds from each browser inside: letters to the others, and back who is there and what they wrote. */
    private function answerPulse(Request $request, OnlineMeeting $meeting, OnlineMeetingPerson $me): JsonResponse
    {
        if ($meeting->status !== 'Live') {
            return response()->json(['status' => $meeting->status]);
        }
        $data = $request->validate([
            'seat' => ['required', 'string', 'size:20'], 'book' => ['nullable', 'string', 'max:40'],
            'letters' => ['nullable', 'array', 'max:30'], 'letters.*.to' => ['required', 'string', 'size:20'], 'letters.*.body' => ['required', 'string', 'max:60000'],
        ]);
        if ($me->seat !== $data['seat']) {
            return response()->json(['message' => 'You are in this meeting from another window.'], 409);
        }

        return response()->json(['status' => 'Live', ...app(MeetingRoom::class)->pulse($meeting, $me, $data['letters'] ?? [], $data['book'] ?? null)]);
    }

    private function writeMinutes(Request $request, OnlineMeeting $meeting, OnlineMeetingPerson $me): void
    {
        $this->mustWrite($meeting, $me);
        $this->saveMinutes($request, $meeting);
    }

    private function saveMinutes(Request $request, OnlineMeeting $meeting): void
    {
        app(MeetingRoom::class)->write($meeting, $request->validate(['minutes' => ['nullable', 'string', 'max:50000']])['minutes'] ?? null);
    }

    private function writePromise(Request $request, OnlineMeeting $meeting, OnlineMeetingPerson $me): void
    {
        $this->mustWrite($meeting, $me);
        $data = $request->validate(['what' => ['required', 'string', 'max:255'], 'person' => ['required', Rule::in($meeting->people()->pluck('id')->all())], 'due_on' => ['nullable', 'date', 'after_or_equal:today']]);
        $person = $meeting->people()->findOrFail($data['person']);
        $meeting->tasks()->create(['institution_id' => $meeting->institution_id, 'what' => $data['what'], 'user_id' => $person->user_id, 'who' => $person->name, 'due_on' => $data['due_on'] ?? null]);
    }

    private function mustWrite(OnlineMeeting $meeting, OnlineMeetingPerson $me): void
    {
        abort_unless($meeting->mayWrite($me), 403, 'Somebody else writes the minutes of this meeting.');
    }
}
