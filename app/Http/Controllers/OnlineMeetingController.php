<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AnswersMeetingRoom;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Group;
use App\Models\InstitutionSetting;
use App\Models\OnlineMeeting;
use App\Models\OnlineMeetingPerson;
use App\Models\OnlineMeetingTask;
use App\Models\User;
use App\Services\MeetingRoom;
use App\Services\MeetingWhatsApp;
use App\Services\OnlineMeetings;
use App\Services\PdfPaper;
use App\Services\VicobaNotices;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Video meetings of the staff. Nobody outside gets in: every page asks for a colleague who is signed in and was asked. */
class OnlineMeetingController extends Controller
{
    use AnswersMeetingRoom;

    public function __construct(private readonly OnlineMeetings $meetings, private readonly MeetingRoom $room) {}

    public function index(Request $request): View
    {
        $id = Tenant::require();
        $mine = fn (): Builder => OnlineMeeting::of($request->user());
        $show = $request->query('show') === 'past' ? 'past' : 'coming';
        // A planned meeting that nobody held goes to the past the day after.
        $coming = fn (Builder $query) => $query->where('status', 'Live')->orWhere(fn (Builder $query) => $query->where('status', 'Planned')->where('starts_at', '>=', today()));
        $week = [now()->startOfWeek(), now()->endOfWeek()];
        $open = OnlineMeetingTask::whereNull('done_at')->where('user_id', $request->user()->id);

        return view('meetings.index', [
            'show' => $show, 'staff' => $this->meetings->staff($id), 'groups' => $this->groups($request)->withCount(['vicobaMembers as many' => fn (Builder $query) => $query->where('is_active', true)])->orderBy('name')->get(), 'portalOn' => InstitutionSetting::getValue($id, 'portal_on') === '1', 'openFor' => $request->integer('group') ?: null,
            'live' => $mine()->where('status', 'Live')->with(['host', 'people'])->get(),
            'meetings' => $mine()->with(['host', 'people', 'group'])
                ->when($show === 'past', fn (Builder $query) => $query->whereNot($coming)->orderByDesc('starts_at'), fn (Builder $query) => $query->where($coming)->orderBy('starts_at'))->listing(),
            'cards' => [
                ['ph-video-camera', 'Running now', number_format($mine()->where('status', 'Live')->count()), 'You can join'],
                ['ph-calendar-dots', 'This week', number_format($mine()->whereIn('status', ['Planned', 'Live'])->whereBetween('starts_at', $week)->count()), number_format($mine()->whereIn('status', ['Planned', 'Live'])->whereDate('starts_at', today())->count()).' today'],
                ['ph-clock-counter-clockwise', 'Held', number_format($mine()->where('status', 'Ended')->count()), number_format($mine()->where('status', 'Ended')->where('starts_at', '>=', now()->startOfMonth())->count()).' this month'],
                ['ph-check-square', 'Follow-ups', number_format((clone $open)->count()), number_format((clone $open)->whereDate('due_on', '<', today())->count()).' late'],
            ],
        ]);
    }

    public function store(Request $request, VicobaNotices $notices): RedirectResponse
    {
        $isNow = $request->boolean('now');
        $data = $this->about($request, $isNow);
        $group = $request->filled('group_id') ? $this->groups($request)->find($request->integer('group_id')) : null;
        if ($request->filled('group_id') && ! $group) {
            throw ValidationException::withMessages(['group_id' => 'Choose a savings group from the list.']);
        }
        $meeting = $this->meetings->plan(Tenant::require(), $request->user(), $data + ['group_id' => $group?->id], $this->chosen($request, $group === null));
        if ($group && $request->boolean('sms')) {
            $notices->onlineMeeting($meeting);
        }
        if ($isNow) {
            $this->meetings->start($meeting);

            return redirect()->route('meet.room', $meeting);
        }

        return redirect()->route('meet.show', $meeting)->with('success', 'The meeting is planned, and those you asked were told.');
    }

    public function update(Request $request, OnlineMeeting $meeting): RedirectResponse
    {
        $this->mustLead($request, $meeting);
        $this->meetings->change($meeting, $this->about($request, false));

        return back()->with('success', 'The meeting is changed. A new time is told to everybody.');
    }

    public function show(Request $request, OnlineMeeting $meeting, MeetingWhatsApp $whatsApp): View
    {
        $this->mustRead($request, $meeting);
        $meeting->load(['host', 'people.user', 'people.client', 'tasks.user', 'institution', 'group', 'documents.author']);

        return view('meetings.show', [
            'meeting' => $meeting, 'leads' => $this->leads($request, $meeting), 'me' => $meeting->people->firstWhere('user_id', $request->user()->id),
            'shares' => $meeting->isOpen() ? $meeting->people->filter(fn (OnlineMeetingPerson $person) => $person->behind() && $person->user_id !== $request->user()->id)->mapWithKeys(fn (OnlineMeetingPerson $person) => [$person->id => $whatsApp->share($meeting, $person)]) : collect(),
            'shareAll' => $whatsApp->share($meeting), 'writer' => $meeting->writer(), 'mayWrite' => $meeting->mayWrite($meeting->people->firstWhere('user_id', $request->user()->id)), 'portalOn' => InstitutionSetting::getValue($meeting->institution_id, 'portal_on') === '1', 'notAsked' => $this->meetings->staff($meeting->institution_id)->whereNotIn('id', $meeting->people->pluck('user_id')),
        ]);
    }

    /** The room. The browser of each colleague is told here who else is inside; picture and sound never pass this server. */
    public function room(Request $request, OnlineMeeting $meeting, MeetingWhatsApp $whatsApp): View|RedirectResponse
    {
        $me = $this->mustBeAsked($request, $meeting);
        if ($meeting->status !== 'Live') {
            return redirect()->route('meet.show', $meeting)->with('error', $meeting->status === 'Planned' ? 'The meeting has not started yet. The page opens the door when it does.' : 'This meeting is over.');
        }
        $request->attributes->set('video', true);

        return view('meetings.room', ['meeting' => $meeting->load(['people.user', 'people.client', 'host']), 'me' => $me, 'leads' => $this->leads($request, $meeting), 'shareAll' => $this->leads($request, $meeting) ? $whatsApp->share($meeting) : null]);
    }

    public function enter(Request $request, OnlineMeeting $meeting): JsonResponse
    {
        return $this->enterRoom($meeting, $this->mustBeAsked($request, $meeting));
    }

    public function pulse(Request $request, OnlineMeeting $meeting): JsonResponse
    {
        return $this->answerPulse($request, $meeting, $this->mustBeAsked($request, $meeting));
    }

    public function leave(Request $request, OnlineMeeting $meeting): Response
    {
        $this->room->leave($meeting, $this->mustBeAsked($request, $meeting), (string) $request->string('seat'));

        return response()->noContent();
    }

    /** What the page of a planned meeting asks: did it start. */
    public function news(Request $request, OnlineMeeting $meeting): JsonResponse
    {
        $this->mustBeAsked($request, $meeting);

        return response()->json(['status' => $meeting->status]);
    }

    public function start(Request $request, OnlineMeeting $meeting): RedirectResponse
    {
        $this->mustLead($request, $meeting);
        $this->meetings->start($meeting);

        return redirect()->route('meet.room', $meeting);
    }

    public function end(Request $request, OnlineMeeting $meeting): RedirectResponse
    {
        $this->mustLead($request, $meeting);
        $next = $this->meetings->end($meeting);

        return redirect()->route('meet.show', $meeting)->with('success', 'The meeting has ended.'.($next ? ' The next one is on '.$next->starts_at->format('D d M, H:i').'.' : ''));
    }

    public function cancel(Request $request, OnlineMeeting $meeting): RedirectResponse
    {
        $this->mustLead($request, $meeting);
        $this->meetings->cancel($meeting, $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']])['reason']);

        return back()->with('success', 'The meeting is cancelled, and everybody was told.');
    }

    public function answer(Request $request, OnlineMeeting $meeting): RedirectResponse
    {
        $person = $this->mustBeAsked($request, $meeting);
        $person->update($request->validate(['answer' => ['required', Rule::in(['yes', 'no'])]]));

        return back()->with('success', $request->input('answer') === 'yes' ? 'You said that you will come.' : 'You said that you cannot come.');
    }

    public function ask(Request $request, OnlineMeeting $meeting): RedirectResponse
    {
        $this->mustLead($request, $meeting);
        $this->meetings->ask($meeting, $this->chosen($request));

        return back()->with('success', 'They were asked, and told.');
    }

    public function leaveOut(Request $request, OnlineMeeting $meeting, OnlineMeetingPerson $person): RedirectResponse
    {
        $this->mustLead($request, $meeting);
        abort_unless($person->online_meeting_id === $meeting->id, 404);
        if (! $meeting->isOpen() || $person->user_id === $meeting->host_id) {
            throw new \DomainException('The host stays, and the list of a meeting that is over is not changed.');
        }
        $person->delete();

        return back()->with('success', $person->name.' is no longer asked.');
    }

    public function minutes(Request $request, OnlineMeeting $meeting): RedirectResponse|JsonResponse
    {
        $this->mustRead($request, $meeting);
        if ($meeting->mayCorrect($request->user())) {
            $this->saveMinutes($request, $meeting);
        } else {
            $this->writeMinutes($request, $meeting, $this->mustBeAsked($request, $meeting));
        }

        return $request->expectsJson() ? response()->json(['saved' => true]) : back()->with('success', 'The minutes are saved.');
    }

    /** Takes away the minutes, or the whole record. What it held, and why it went, stays in the audit trail. */
    public function destroy(Request $request, OnlineMeeting $meeting): RedirectResponse
    {
        $this->mustRead($request, $meeting);
        $data = $request->validate(['what' => ['required', Rule::in(['minutes', 'record'])], 'reason' => ['required', 'string', 'min:3', 'max:255']]);
        if ($data['what'] === 'minutes') {
            abort_unless($meeting->mayCorrect($request->user()), 403, 'Only its host, whoever wrote them or a director deletes the minutes.');
            $this->meetings->clearMinutes($meeting, $data['reason']);

            return back()->with('success', 'The minutes are deleted.');
        }
        abort_unless($meeting->mayDelete($request->user()), 403, 'Only its host or a director deletes the record of a meeting.');
        $this->meetings->delete($meeting, $data['reason']);

        return redirect()->route('meet.records', $meeting->status === 'Ended' ? [] : ['show' => 'off'])->with('success', 'The record is deleted.');
    }

    public function promise(Request $request, OnlineMeeting $meeting): RedirectResponse|JsonResponse
    {
        $this->writePromise($request, $meeting, $this->mustBeAsked($request, $meeting));

        return $request->expectsJson() ? response()->json(['saved' => true]) : back()->with('success', 'It is written down.');
    }

    /** Gives the pen to one of those asked, such as the secretary. */
    public function writer(Request $request, OnlineMeeting $meeting, OnlineMeetingPerson $person): RedirectResponse|JsonResponse
    {
        $this->mustLead($request, $meeting);
        abort_unless($person->online_meeting_id === $meeting->id, 404);
        $meeting->people()->update(['writes' => false]);
        $person->update(['writes' => true]);

        return $request->expectsJson() ? response()->json(['saved' => true]) : back()->with('success', $person->name.' writes the minutes.');
    }

    /** Somebody who sat with another, around one phone, was there too. */
    public function present(Request $request, OnlineMeeting $meeting, OnlineMeetingPerson $person): RedirectResponse
    {
        $this->mustLead($request, $meeting);
        abort_unless($person->online_meeting_id === $meeting->id, 404);
        if (! in_array($meeting->status, ['Live', 'Ended'], true) || ($person->joined_at && ! $person->by_hand)) {
            throw new \DomainException('This is marked by hand only for somebody who did not join by phone or computer, once the meeting has started.');
        }
        $person->update($person->by_hand ? ['by_hand' => false, 'joined_at' => null] : ['by_hand' => true, 'joined_at' => $meeting->started_at]);

        return back()->with('success', $person->name.($person->by_hand ? ' was there.' : ' was not there.'));
    }

    /** What was decided, by SMS to every member of the group, once. */
    public function tell(Request $request, OnlineMeeting $meeting, VicobaNotices $notices): RedirectResponse
    {
        $this->mustLead($request, $meeting);
        $words = $request->validate(['words' => ['required', 'string', 'min:5', 'max:300']])['words'];
        if (! $meeting->group || $meeting->status !== 'Ended' || $meeting->told_at) {
            throw new \DomainException('This goes once, after a meeting of a savings group.');
        }
        $meeting->update(['told_at' => now()]);
        $sent = $notices->decided($meeting, $words);
        AuditLog::record('UPDATE', $meeting, $meeting->number, "Sent what was decided to {$sent} members by SMS: {$words}");

        return back()->with('success', "It goes to {$sent} members by SMS.");
    }

    public function tasks(Request $request): View
    {
        Tenant::require();
        $user = $request->user();
        $show = $request->query('show') === 'done' ? 'done' : 'open';
        // Their own, and what others promised at the meetings they hold.
        $mine = fn (): Builder => OnlineMeetingTask::where(fn (Builder $query) => $query->where('user_id', $user->id)->orWhereHas('meeting', fn (Builder $query) => $query->where('host_id', $user->id)));
        $open = $mine()->whereNull('done_at')->get();

        return view('meetings.tasks', [
            'show' => $show, 'tasks' => $mine()->with(['user', 'meeting'])->when($show === 'done', fn (Builder $query) => $query->whereNotNull('done_at')->orderByDesc('done_at'), fn (Builder $query) => $query->whereNull('done_at')->orderByRaw('due_on is null')->orderBy('due_on'))->listing(),
            'cards' => [
                ['ph-user', 'Yours', number_format($open->where('user_id', $user->id)->count()), 'Not done yet'],
                ['ph-clock-countdown', 'Late', number_format($open->filter->isLate()->count()), 'Past the day'],
                ['ph-users-three', 'Of others', number_format($open->where('user_id', '!==', $user->id)->count()), 'From meetings you hold'],
                ['ph-check-circle', 'Done', number_format($mine()->where('done_at', '>=', now()->startOfMonth())->count()), 'This month'],
            ],
        ]);
    }

    /** Every meeting that was held, or was planned and not held: when, about what, and what came of it. */
    public function records(Request $request): View
    {
        $user = $request->user();
        $filter = $this->recordFilter($request);
        $held = fn (): Builder => OnlineMeeting::query()->readBy($user)->where('status', 'Ended');
        $people = OnlineMeetingPerson::whereIn('online_meeting_id', $held()->select('id'));
        $asked = (clone $people)->count();

        return view('meetings.records', [
            'filter' => $filter, 'meetings' => $this->recordsOf($user, $filter)->with(['host', 'people', 'group', 'tasks', 'documents'])->orderByDesc('starts_at')->listing(),
            'groups' => Group::query()->whereIn('id', $held()->whereNotNull('group_id')->select('group_id'))->orderBy('name')->pluck('name', 'id'), 'staff' => $this->meetings->staff(Tenant::require())->where('id', '!==', $user->id), 'seesAll' => $user->can('meetings.records'),
            'cards' => [
                ['ph-notebook', 'Meetings held', number_format($held()->count()), number_format($held()->where('starts_at', '>=', now()->startOfMonth())->count()).' this month'],
                ['ph-users-three', 'Came', $asked ? round((clone $people)->whereNotNull('joined_at')->count() / $asked * 100).'%' : '0%', 'Of all who were asked'],
                ['ph-note-pencil', 'Without minutes', number_format($held()->where(fn (Builder $query) => $query->whereNull('minutes')->orWhere('minutes', ''))->count()), 'Nothing was written'],
                ['ph-check-square', 'Follow-ups', number_format(OnlineMeetingTask::whereNull('done_at')->whereIn('online_meeting_id', $held()->select('id'))->count()), 'Not done yet'],
            ],
        ]);
    }

    /** A meeting held face to face, written down afterwards. */
    public function keep(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'], 'place' => ['required', 'string', 'max:120'], 'agenda' => ['nullable', 'string', 'max:5000'], 'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'time' => ['required', 'date_format:H:i'],
            'minutes_long' => ['required', Rule::in(array_keys(OnlineMeeting::LENGTHS))], 'minutes' => ['nullable', 'string', 'max:50000'], 'others' => ['nullable', 'string', 'max:3000'], 'files' => ['nullable', 'array', 'max:10'], 'files.*' => Document::fileRules(true),
        ]);
        $begins = CarbonImmutable::parse($data['day'].' '.$data['time']);
        if ($begins->isFuture()) {
            throw ValidationException::withMessages(['time' => 'This is for a meeting that was held already. Plan one that is still to come.']);
        }
        $others = collect(preg_split('/[\r\n,;]+/', (string) ($data['others'] ?? '')))->map(fn (string $name) => mb_substr(trim($name), 0, 120))->filter()->unique()->take(200)->values()->all();
        $meeting = $this->meetings->keep(Tenant::require(), $request->user(), ['title' => $data['title'], 'place' => $data['place'], 'agenda' => $data['agenda'] ?? null, 'starts_at' => $begins, 'minutes_long' => (int) $data['minutes_long'], 'minutes' => $data['minutes'] ?? null], $this->chosen($request, false), $others);
        $this->attach($meeting, $data['files'] ?? [], 'Signed minutes');

        return redirect()->route('meet.show', $meeting)->with('success', 'The meeting is in the records.');
    }

    /** The register on paper, as it is filtered on the page. */
    public function register(Request $request): Response
    {
        $filter = $this->recordFilter($request);
        $meetings = $this->recordsOf($request->user(), $filter)->searched($filter['search'] ?? null)->with(['host', 'people', 'group', 'tasks'])->orderBy('starts_at')->limit(1000)->get();

        return PdfPaper::show('meetings.register', ['meetings' => $meetings, 'filter' => $filter, 'institution' => Tenant::institution()], 'Register of meetings.pdf', 'landscape');
    }

    /** Signed minutes, the list of who came, or what was shown. */
    public function papers(Request $request, OnlineMeeting $meeting): RedirectResponse
    {
        $this->mustLead($request, $meeting);
        $data = $request->validate(['files' => ['required', 'array', 'max:10'], 'files.*' => Document::fileRules(true), 'type' => ['required', Rule::in(OnlineMeeting::PAPERS)]]);
        $this->attach($meeting, $data['files'], $data['type']);

        return back()->with('success', 'It is kept with the meeting.');
    }

    /** @param  list<UploadedFile>  $files */
    private function attach(OnlineMeeting $meeting, array $files, string $type): void
    {
        foreach ($files as $file) {
            AuditLog::record('DOCUMENT_ADD', $meeting, $meeting->number, $type.' added: '.Document::attach($meeting, $file, $type)->name);
        }
    }

    /** @return array<string, mixed> */
    private function recordFilter(Request $request): array
    {
        return $request->validate(['show' => ['nullable', Rule::in(['held', 'off'])], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'], 'group' => ['nullable', 'integer'], 'how' => ['nullable', Rule::in(['online', 'room'])], 'search' => ['nullable', 'string', 'max:100']]) + ['show' => 'held'];
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return Builder<OnlineMeeting>
     */
    private function recordsOf(User $user, array $filter): Builder
    {
        return OnlineMeeting::query()->readBy($user)
            ->when($filter['show'] === 'off', fn (Builder $query) => $query->where(fn (Builder $any) => $any->where('status', 'Cancelled')->orWhere(fn (Builder $missed) => $missed->where('status', 'Planned')->where('starts_at', '<', today()))), fn (Builder $query) => $query->where('status', 'Ended'))
            ->when($filter['from'] ?? null, fn (Builder $query, string $day) => $query->where('starts_at', '>=', $day))
            ->when($filter['to'] ?? null, fn (Builder $query, string $day) => $query->where('starts_at', '<', CarbonImmutable::parse($day)->addDay()))
            ->when($filter['group'] ?? null, fn (Builder $query, $id) => $query->where('group_id', $id))
            ->when($filter['how'] ?? null, fn (Builder $query, string $how) => $how === 'room' ? $query->whereNotNull('place') : $query->whereNull('place'));
    }

    public function finish(Request $request, OnlineMeetingTask $task): RedirectResponse
    {
        abort_unless(in_array($request->user()->id, [$task->user_id, $task->meeting?->host_id], true), 404);
        $task->update(['done_at' => $task->done_at ? null : now()]);

        return back()->with('success', $task->done_at ? 'Done.' : 'It is open again.');
    }

    public function paper(Request $request, OnlineMeeting $meeting): Response
    {
        $this->mustRead($request, $meeting);

        return PdfPaper::show('meetings.paper', ['meeting' => $meeting->load(['host', 'people', 'tasks.user', 'institution'])], 'Minutes '.$meeting->number.'.pdf');
    }

    /** @return array<string, mixed> */
    private function about(Request $request, bool $isNow): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'], 'agenda' => ['nullable', 'string', 'max:5000'],
            'day' => [$isNow ? 'nullable' : 'required', 'date', 'after_or_equal:today'], 'time' => [$isNow ? 'nullable' : 'required', 'date_format:H:i'],
            'minutes_long' => ['required', Rule::in(array_keys(OnlineMeeting::LENGTHS))], 'repeats' => ['nullable', Rule::in(array_keys(OnlineMeeting::REPEATS))],
        ]);
        $begins = $isNow ? CarbonImmutable::now() : CarbonImmutable::parse($data['day'].' '.$data['time']);
        if (! $isNow && $begins->isPast()) {
            throw ValidationException::withMessages(['time' => 'That time has passed. Choose a later one, or press “Meet now”.']);
        }

        return ['title' => $data['title'], 'agenda' => $data['agenda'] ?? null, 'starts_at' => $begins, 'minutes_long' => (int) $data['minutes_long'], 'repeats' => $isNow ? null : ($data['repeats'] ?? null)];
    }

    /** @return list<int> */
    private function chosen(Request $request, bool $isNeeded = true): array
    {
        $ids = $request->validate(['staff' => [$isNeeded ? 'required' : 'nullable', 'array'], 'staff.*' => ['integer', Rule::exists('users', 'id')->where('institution_id', Tenant::require())]], ['staff.required' => 'Choose at least one colleague.'])['staff'] ?? [];

        return array_map('intval', $ids);
    }

    /** @return Builder<Group> Savings groups this person looks after. */
    private function groups(Request $request): Builder
    {
        $may = $request->user()->can('vicoba.manage') && Tenant::institution()?->appInstalled('vicoba');

        return Group::query()->where('is_vicoba', true)->where('is_active', true)->when(! $may, fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    private function leads(Request $request, OnlineMeeting $meeting): bool
    {
        return $meeting->host_id === $request->user()->id;
    }

    private function mustLead(Request $request, OnlineMeeting $meeting): void
    {
        $this->mustBeAsked($request, $meeting);
        abort_unless($this->leads($request, $meeting), 403, 'Only the host of the meeting does this.');
    }

    private function mustRead(Request $request, OnlineMeeting $meeting): void
    {
        abort_unless($meeting->mayRead($request->user()), 404);
    }

    /** To everybody else the meeting does not exist, whatever address they hold. */
    private function mustBeAsked(Request $request, OnlineMeeting $meeting): OnlineMeetingPerson
    {
        $person = $meeting->people()->where('user_id', $request->user()->id)->first();
        abort_unless($person !== null, 404);

        return $person;
    }
}
