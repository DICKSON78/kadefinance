<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AnswersMeetingRoom;
use App\Models\OnlineMeetingPerson;
use App\Services\MeetingRoom;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The online meeting of a savings group, for its members, who signed in with the code sent to their phone. Meetings of the staff are never here. */
class PortalMeetingController extends Controller
{
    use AnswersMeetingRoom;

    public function show(Request $request, string $code, int $meeting): View
    {
        $me = $this->me($request, $meeting);
        $meeting = $me->meeting->load(['people.user', 'people.client', 'tasks', 'host', 'group']);
        if ($meeting->status === 'Live') {
            $request->attributes->set('video', true);
        }

        return view('portal.meeting', ['meeting' => $meeting, 'me' => $me]);
    }

    public function enter(Request $request, string $code, int $meeting): JsonResponse
    {
        $me = $this->me($request, $meeting);

        return $this->enterRoom($me->meeting, $me);
    }

    public function pulse(Request $request, string $code, int $meeting): JsonResponse
    {
        $me = $this->me($request, $meeting);

        return $this->answerPulse($request, $me->meeting, $me);
    }

    public function leave(Request $request, string $code, int $meeting, MeetingRoom $room): Response
    {
        $me = $this->me($request, $meeting);
        $room->leave($me->meeting, $me, (string) $request->string('seat'));

        return response()->noContent();
    }

    public function answer(Request $request, string $code, int $meeting): RedirectResponse
    {
        $this->me($request, $meeting)->update($request->validate(['answer' => ['required', Rule::in(['yes', 'no'])]]));

        return back()->with('success', __('Thank you. The group sees your answer.'));
    }

    public function minutes(Request $request, string $code, int $meeting): JsonResponse
    {
        $me = $this->me($request, $meeting);
        abort_unless($me->meeting->status === 'Live', 403);
        $this->writeMinutes($request, $me->meeting, $me);

        return response()->json(['saved' => true]);
    }

    public function promise(Request $request, string $code, int $meeting): JsonResponse
    {
        $me = $this->me($request, $meeting);
        abort_unless($me->meeting->status === 'Live', 403);
        $this->writePromise($request, $me->meeting, $me);

        return response()->json(['saved' => true]);
    }

    /** Asked, and still a member of the group. For everybody else the meeting does not exist. */
    private function me(Request $request, int $meeting): OnlineMeetingPerson
    {
        abort_unless(Tenant::institution()?->appInstalled('meetings') ?? false, 404);

        return OnlineMeetingPerson::forClient($request->attributes->get('client'))->where('online_meeting_id', $meeting)->with('meeting')->firstOrFail();
    }
}
