<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\CrmContact;
use App\Models\CrmTask;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\OfficerTarget;
use App\Models\User;
use App\Services\ClientTimeline;
use App\Services\Crm;
use App\Services\ListCards;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CrmController extends Controller
{
    public function __construct(private readonly Crm $crm) {}

    public function index(Request $request): View
    {
        $id = $this->institution();
        $user = $request->user();
        $sees = $this->sees($request);
        $board = $this->crm->board($id, $sees);
        $year = Lead::where('created_at', '>=', today()->subYear())->when($sees, fn ($query) => $query->where('assigned_to', $sees))->get(['status', 'source']);

        return view('crm.index', [
            'trend' => $this->crm->trend($sees), 'counts' => ['late' => CrmTask::open()->where('assigned_to', $user->id)->whereDate('due_on', '<', today())->count(), 'next' => CrmTask::open()->where('assigned_to', $user->id)->whereDate('due_on', '>', today())->count(), 'leads' => Lead::open()->when($sees, fn ($query) => $query->where('assigned_to', $sees))->whereDate('follow_up_on', '<=', today())->count()],
            'board' => $board, 'mine' => $this->crm->targets($id, CarbonImmutable::today(), $user->id)->first(), 'team' => $user->can('crm.manage') ? $this->crm->targets($id, CarbonImmutable::today())->whereNotNull('target')->sortByDesc('part')->values() : collect(),
            'tasks' => CrmTask::open()->with(['client', 'lead'])->where('assigned_to', $user->id)->whereDate('due_on', '<=', today())->orderBy('due_on')->orderBy('due_at')->get(),
            'sources' => $year->groupBy('source')->map(fn (Collection $rows, string $source): array => ['name' => Lead::SOURCES[$source] ?? $source, 'all' => $rows->count(), 'won' => $rows->where('status', 'Applied')->count()])->sortByDesc('all')->values(),
            'won' => ($closed = $year->whereIn('status', ['Applied', 'Lost'])->count()) ? round($year->where('status', 'Applied')->count() / $closed * 100) : null, 'back' => $this->crm->toWinBack(),
        ]);
    }

    public function board(Request $request): View
    {
        return view('crm.board', $this->crm->board($this->institution(), $this->sees($request)) + ['officers' => $request->user()->can('crm.manage') ? $this->officers() : collect(), 'officer' => $request->integer('officer') ?: null]);
    }

    public function move(Request $request, Lead $lead): RedirectResponse|JsonResponse
    {
        $stage = LeadStage::findOrFail($request->validate(['stage' => ['required', Tenant::exists('lead_stages')]])['stage']);
        try {
            $this->crm->move($lead, $stage);
        } catch (\DomainException $problem) {
            return $request->expectsJson() ? response()->json(['message' => $problem->getMessage()], 422) : back()->withErrors(['general' => $problem->getMessage()]);
        }

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', $lead->full_name.' is now at '.$stage->name.'.');
    }

    public function stages(Request $request): RedirectResponse
    {
        $id = $this->institution();
        $data = $request->validate(['stages' => ['required', 'array', 'min:2', 'max:10'], 'stages.*.id' => ['nullable', Tenant::exists('lead_stages')], 'stages.*.name' => ['required', 'string', 'max:60', 'distinct'], 'stages.*.chance' => ['required', 'integer', 'between:0,100']]);
        DB::transaction(function () use ($data, $id): void {
            $kept = [];
            foreach (array_values($data['stages']) as $place => $row) {
                $stage = LeadStage::findOr($row['id'] ?? 0, fn () => new LeadStage(['institution_id' => $id]));
                $stage->fill(['name' => $row['name'], 'chance' => $row['chance'], 'place' => $place])->save();
                $kept[] = $stage->id;
            }
            // Leads of a stage that is gone go back to the first one.
            Lead::whereNotNull('lead_stage_id')->whereNotIn('lead_stage_id', $kept)->update(['lead_stage_id' => $kept[0]]);
            LeadStage::whereNotIn('id', $kept)->delete();
        });

        return back()->with('success', 'The stages are saved.');
    }

    public function tasks(Request $request): View
    {
        $this->institution();
        $sees = $this->sees($request);
        $show = $request->query('show', 'now');
        $month = CarbonImmutable::createFromFormat('!Y-m', preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('month')) ? $request->query('month') : today()->format('Y-m'));
        // An officer also sees what they asked of a colleague.
        $tasks = CrmTask::with(['client', 'lead', 'officer'])->when($sees, fn ($query) => $query->where(fn ($own) => $own->where('assigned_to', $sees)->when(! $request->user()->can('crm.manage'), fn ($own) => $own->orWhere('created_by', $sees))));

        return view('crm.tasks', ['cards' => app(ListCards::class)->tasks($tasks),
            'show' => $show, 'month' => $month, 'officer' => $request->integer('officer') ?: null, 'officers' => $this->officers(),
            'counts' => ['now' => (clone $tasks)->open()->whereDate('due_on', '<=', today())->count(), 'next' => (clone $tasks)->open()->whereDate('due_on', '>', today())->count()],
            'tasks' => match ($show) {
                'calendar' => (clone $tasks)->whereDate('due_on', '>=', $month->startOfMonth())->whereDate('due_on', '<=', $month->endOfMonth())->orderBy('due_at')->get(),
                'done' => (clone $tasks)->whereNotNull('done_at')->latest('done_at')->listing(),
                'next' => (clone $tasks)->open()->whereDate('due_on', '>', today())->orderBy('due_on')->orderBy('due_at')->listing(),
                default => (clone $tasks)->open()->whereDate('due_on', '<=', today())->orderBy('due_on')->orderBy('due_at')->listing(),
            },
            'leads' => in_array($show, ['now', 'calendar'], true) ? Lead::open()->whereNotNull('follow_up_on')->when($sees, fn ($query) => $query->where('assigned_to', $sees))
                ->when($show === 'now', fn ($query) => $query->whereDate('follow_up_on', '<=', today()), fn ($query) => $query->whereDate('follow_up_on', '>=', $month->startOfMonth())->whereDate('follow_up_on', '<=', $month->endOfMonth()))->orderBy('follow_up_on')->get() : collect(),
            'clients' => Client::where('is_active', true)->orderBy('first_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'client_no']),
        ]);
    }

    public function storeTask(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'kind' => ['required', Rule::in(array_keys(CrmTask::KINDS))], 'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'], 'due_at' => ['nullable', 'date_format:H:i'], 'note' => ['nullable', 'string', 'max:2000'],
            'assigned_to' => ['nullable', Tenant::exists('users')->where('is_active', true)], 'client_id' => ['nullable', 'prohibits:lead_id', Tenant::exists('clients')], 'lead_id' => ['nullable', Tenant::exists('leads')],
        ]);
        $data['assigned_to'] ??= $request->user()->id;
        CrmTask::create($data + ['institution_id' => $this->institution(), 'created_by' => $request->user()->id]);

        return back()->with('success', 'The task is on the list for '.Carbon::parse($data['due_on'])->format('d M Y').'.');
    }

    public function finishTask(Request $request, CrmTask $task): RedirectResponse
    {
        $this->ensureMine($request, $task);
        $data = $request->validate(['result' => ['required', 'string', 'max:2000'], 'next_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today']]);
        try {
            $next = $this->crm->finish($task, $data['result'], $data['next_on'] ?? null, $request->user()->id);
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()]);
        }

        return back()->with('success', 'Done.'.($next ? ' The next one is on '.$next->due_on->format('d M Y').'.' : ''));
    }

    public function destroyTask(Request $request, CrmTask $task): RedirectResponse
    {
        $this->ensureMine($request, $task);
        abort_if($task->done_at !== null, 403, 'What was done stays on record.');
        $task->delete();

        return back()->with('success', 'The task is removed.');
    }

    public function timeline(Request $request, Client $client, ClientTimeline $timeline): View
    {
        $data = $request->validate(['kind' => ['nullable', Rule::in(array_keys(ClientTimeline::KINDS))], 'before' => ['nullable', 'date']]);

        return view('crm.timeline', $timeline->of($client, $request->user(), $data['kind'] ?? null, isset($data['before']) ? Carbon::parse($data['before']) : null) + [
            'client' => $client, 'kind' => $data['kind'] ?? null, 'before' => $data['before'] ?? null, 'officers' => $this->officers(), 'tasks' => CrmTask::open()->with('officer')->where('client_id', $client->id)->orderBy('due_on')->get(),
        ]);
    }

    public function storeContact(Request $request, Client $client): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(array_keys(CrmTask::KINDS))], 'note' => ['required', 'string', 'max:2000'], 'next_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'], 'next' => ['nullable', 'required_with:next_on', 'string', 'max:255']]);
        DB::transaction(function () use ($data, $client, $request): void {
            CrmContact::create(['institution_id' => $client->institution_id, 'client_id' => $client->id, 'kind' => $data['kind'], 'note' => $data['note'], 'happened_at' => now(), 'created_by' => $request->user()->id]);
            if (isset($data['next_on'])) {
                CrmTask::create(['institution_id' => $client->institution_id, 'client_id' => $client->id, 'kind' => 'Call', 'title' => $data['next'], 'due_on' => $data['next_on'], 'assigned_to' => $request->user()->id, 'created_by' => $request->user()->id]);
            }
        });

        return back()->with('success', 'Written down.');
    }

    public function targets(Request $request): View
    {
        $month = $this->month($request->query('month'));
        $mayManage = $request->user()->can('crm.manage');

        return view('crm.targets', ['month' => $month, 'rows' => $this->crm->targets($this->institution(), $month, $mayManage ? null : $request->user()->id), 'mayManage' => $mayManage]);
    }

    public function saveTargets(Request $request): RedirectResponse
    {
        $id = $this->institution();
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'targets' => ['required', 'array'], 'targets.*.clients' => ['nullable', 'integer', 'between:0,100000'], 'targets.*.loans' => ['nullable', 'integer', 'between:0,100000'], 'targets.*.lent' => ['nullable', 'numeric', 'between:0,1000000000000'], 'targets.*.collected' => ['nullable', 'numeric', 'between:0,1000000000000']]);
        $month = $this->month($data['month'])->toDateString();
        foreach (User::where('institution_id', $id)->whereKey(array_keys($data['targets']))->pluck('id') as $userId) {
            $row = array_map(fn ($value) => $value ?? 0, array_intersect_key($data['targets'][$userId], OfficerTarget::PARTS));
            $target = OfficerTarget::where('user_id', $userId)->whereDate('month', $month)->first();
            if (array_sum($row) <= 0) {
                $target?->delete();
            } else {
                ($target ?? new OfficerTarget(['institution_id' => $id, 'user_id' => $userId, 'month' => $month]))->fill($row)->save();
            }
        }
        AuditLog::record('UPDATE', Tenant::institution(), 'TARGETS', 'Set the targets of '.$this->month($data['month'])->format('F Y'));

        return back()->with('success', 'The targets are saved.');
    }

    private function institution(): int
    {
        return Tenant::require();
    }

    /** Whose work is shown: officers see their own, whoever manages sees everybody or one they choose. */
    private function sees(Request $request): ?int
    {
        return $request->user()->can('crm.manage') ? ($request->integer('officer') ?: null) : $request->user()->id;
    }

    private function ensureMine(Request $request, CrmTask $task): void
    {
        abort_unless($request->user()->can('crm.manage') || in_array($request->user()->id, [$task->assigned_to, $task->created_by], true), 403, 'This is a task of somebody else.');
    }

    private function month(?string $text): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $text) ? $text : today()->format('Y-m'));
    }

    /** @return Collection<int, User> */
    private function officers(): Collection
    {
        return User::where('institution_id', Tenant::currentId())->where('is_active', true)->orderBy('name')->get(['id', 'name'])->toBase();
    }
}
