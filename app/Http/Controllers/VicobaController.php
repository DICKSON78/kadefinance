<?php

namespace App\Http\Controllers;

use App\Exceptions\ClosedPeriodException;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Center;
use App\Models\Client;
use App\Models\Group;
use App\Models\OnlineMeeting;
use App\Models\VicobaAttendance;
use App\Models\VicobaFine;
use App\Models\VicobaFundLedger;
use App\Models\VicobaLoan;
use App\Models\VicobaLoanRequest;
use App\Models\VicobaMeeting;
use App\Models\VicobaMember;
use App\Models\VicobaTerm;
use App\Services\Approvals;
use App\Services\GroupReadiness;
use App\Services\PdfPaper;
use App\Services\VicobaLeaders;
use App\Services\VicobaLoans;
use App\Services\VicobaMeetings;
use App\Services\VicobaMoney;
use App\Services\VicobaNotices;
use App\Services\VicobaPassbook;
use App\Services\VicobaShareOuts;
use App\Support\Tenant;
use App\Support\VicobaRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VicobaController extends Controller
{
    protected function institution()
    {
        return Tenant::institution()
            ?? Auth::user()?->institution;
    }

    public function index(GroupReadiness $readiness)
    {
        $groups = Group::where('is_vicoba', true)
            ->withCount(['vicobaMembers as members_count' => fn ($query) => $query->where('is_active', true)])
            ->withSum('vicobaMembers as shares_total', 'share_capital')
            ->orderBy('name')->get();

        $openLoans = VicobaLoan::whereIn('group_id', $groups->modelKeys())->where('status', 'Open')->with('repayments')->get();
        $openBalance = (float) $openLoans->sum('balance');
        $lateBalance = (float) $openLoans->filter(fn (VicobaLoan $loan) => $loan->arrears > 0)->sum('balance');

        // Debts cleared with shares, and what a group already had on its first day, are not money of the month.
        $entries = VicobaFundLedger::whereIn('group_id', $groups->modelKeys())->whereDate('happened_on', '>=', now()->startOfMonth()->subMonths(5))
            ->where(fn ($query) => $query->whereNull('category')->orWhereNotIn('category', [VicobaMoney::NO_CASH, 'Start']))->get(['happened_on', 'direction', 'amount']);
        $meetings = VicobaMeeting::whereIn('group_id', $groups->modelKeys())
            ->whereDate('meeting_date', '>=', now()->startOfMonth())->count();

        return view('vicoba.index', [
            'groups' => $groups,
            'moneyIn' => $this->monthly($entries->where('direction', 'in'), 'happened_on', 'amount'),
            'moneyOut' => $this->monthly($entries->where('direction', 'out'), 'happened_on', 'amount'),
            'openBalance' => $openBalance,
            'openLoans' => $openLoans->count(),
            'lateRatio' => $openBalance > 0 ? round($lateBalance / $openBalance * 100, 1) : null,
            'meetingsThisMonth' => $meetings,
            'readiness' => $readiness->forGroups($groups)->countBy('status'),
        ]);
    }

    /**
     * Totals for the last six months, this one included. A month without activity shows as zero.
     *
     * @return Collection<string, float>
     */
    private function monthly(Collection $rows, string $date, string $amount): Collection
    {
        $totals = $rows->groupBy(fn ($row) => $row->{$date}->format('Y-m'))->map(fn ($month) => (float) $month->sum($amount));

        return collect(range(5, 0))->mapWithKeys(function (int $ago) use ($totals): array {
            $month = now()->startOfMonth()->subMonths($ago);

            return [$month->format('M') => $totals->get($month->format('Y-m'), 0.0)];
        });
    }

    public function create(): View
    {
        return view('vicoba.create', ['group' => new Group(['vicoba_config' => VicobaRules::START]), 'branches' => Branch::orderBy('name')->get(), 'centers' => Center::orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', $this->nameOnce()],
            'description' => ['nullable', 'string'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'center_id' => ['nullable', Tenant::exists('centers')],
            'cycle_started_at' => ['nullable', 'date', 'before_or_equal:today', 'after:-3 years'],
            ...VicobaRules::validation(true),
        ]);

        $group = VicobaRules::newGroup(Tenant::idForCreate(), $data['name'], VicobaRules::fromRequest($request, $data), [
            'description' => $data['description'] ?? 'VICOBA group', 'branch_id' => $data['branch_id'] ?? null, 'center_id' => $data['center_id'] ?? null,
            ...(filled($data['cycle_started_at'] ?? null) ? ['cycle_started_at' => $data['cycle_started_at']] : []),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'CREATE', 'entity_type' => 'VicobaGroup',
            'entity_id' => $group->id, 'entity_code' => $group->code,
            'summary' => 'Created VICOBA group '.$group->name,
            'new_values' => ['name' => $group->name, 'code' => $group->code],
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => Tenant::idForCreate(),
        ]);

        return redirect()->route('vicoba.members.add', $group)->with('success', 'VICOBA group created ('.$group->code.'). Now add its members.');
    }

    /** The name and the rules are separate forms, so a form changes only what it sent. */
    public function update(Request $request, Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $rules = VicobaRules::validation(false);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', $this->nameOnce($group)],
            'cycle_started_at' => ['nullable', 'date', 'before_or_equal:today', 'after:-3 years'],
            'description' => ['nullable', 'string'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'center_id' => ['nullable', Tenant::exists('centers')],
            ...$rules,
        ]);

        $config = VicobaRules::fromRequest($request, $data);
        if (isset($config['share_value']) && (float) $config['share_value'] !== (float) $group->config['share_value'] && $group->cycle_status === 'Active' && $group->members_share_capital > 0) {
            throw ValidationException::withMessages(['share_value' => 'Members already hold shares at TZS '.number_format($group->config['share_value']).'. The value of a share can change only after a share-out, before new shares are bought.']);
        }

        $started = $data['cycle_started_at'] ?? null;
        if ($started && ! CarbonImmutable::parse($started)->isSameDay($group->cycle_started_at ?? '1970-01-01')) {
            $first = $group->fundLedger()->where('cycle_number', $group->cycle_number)->min('happened_on');
            if (($first && $started > substr((string) $first, 0, 10)) || ($group->last_share_out_at && CarbonImmutable::parse($started)->lt($group->last_share_out_at))) {
                throw ValidationException::withMessages(['cycle_started_at' => 'The cycle begins after the last share-out and on or before the first money written in it.']);
            }
        } else {
            $started = null;
        }
        $changes = VicobaRules::changes($group, $config);
        $wasRunning = $group->isRunning();

        $group->update([
            ...($started ? ['cycle_started_at' => $started] : []),
            'name' => $data['name'],
            'description' => $data['description'] ?? $group->description,
            'branch_id' => $data['branch_id'] ?? null,
            'center_id' => $data['center_id'] ?? null,
            'vicoba_config' => array_merge($group->config, $config),
        ]);
        if ($changes !== []) {
            $group->ruleChanges()->create(['institution_id' => $group->institution_id, 'changes' => $changes, 'cycle_number' => $group->cycle_number, 'changed_by' => Auth::id(), 'agreed_by' => app(Approvals::class)->checker()?->id]);
        }
        $said = collect($changes)->map(fn (array $one, string $key) => strtolower(VicobaRules::LABELS[$key] ?? $key).' '.VicobaRules::say($key, $one['from']).' to '.VicobaRules::say($key, $one['to']))->implode(', ');

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'UPDATE', 'entity_type' => 'VicobaGroup',
            'entity_id' => $group->id, 'entity_code' => $group->code,
            'summary' => 'Updated VICOBA group '.$group->name.($said !== '' ? ($wasRunning ? ' in the middle of cycle '.$group->cycle_number : '').': '.$said : ''),
            'old_values' => array_map(fn (array $one) => $one['from'], $changes), 'new_values' => ['name' => $group->name] + array_map(fn (array $one) => $one['to'], $changes),
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $group->institution_id,
        ]);

        return redirect()->route('vicoba.edit', $group->id)->with('success', 'Group settings saved.');
    }

    public function edit(Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        return view('vicoba.edit', [
            'institution' => $this->institution(),
            'group' => $group->load('branch', 'center'),
            'branches' => Branch::orderBy('name')->get(),
            'centers' => Center::orderBy('name')->get(),
            'changes' => $group->ruleChanges()->with(['author', 'checker'])->latest('id')->limit(20)->get(),
        ]);
    }

    public function memberUpdate(Request $request, Group $group, VicobaMember $member)
    {
        if (! $group->is_vicoba || $group->id !== $member->group_id) {
            abort(404);
        }

        $data = $request->validate([
            'role' => ['nullable', Rule::in(['Member', ...VicobaTerm::ROLES])],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($data['role'] ?? null) {
            app(VicobaLeaders::class)->appoint($group, $member, $data['role'], today()->toImmutable());
        }
        if ($request->has('is_active')) {
            abort_unless($request->user()->can('vicoba.decide'), 403);
            $member->is_active = (bool) $request->boolean('is_active');
            if (! $member->is_active && ($ties = $member->ties())) {
                throw ValidationException::withMessages(['general' => $member->name.' '.$ties.'. Settle it with “Leaves the group” on the members page, so that the money is paid or taken.']);
            }
            if ($member->is_active) {
                $this->attempt('general', fn () => VicobaRules::mayJoin($group, $member->client));
            }
            $member->left_at = $member->is_active ? null : today();
            if (! $member->is_active) {
                $member->terms()->whereNull('ended_on')->update(['ended_on' => today()]);
                $member->role = 'Member';
            }
        }
        $member->save();

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'UPDATE', 'entity_type' => 'VicobaMember',
            'entity_id' => $member->id, 'entity_code' => $member->member_no,
            'summary' => 'Updated VICOBA member '.$member->member_no,
            'new_values' => ['role' => $member->role, 'is_active' => (bool) $member->is_active],
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $group->institution_id,
        ]);

        return back()->with('success', 'Member updated.');
    }

    public function show(Group $group, GroupReadiness $readiness)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $group->load(['members', 'meetings' => fn ($query) => $query->withCount('items')->orderByDesc('meeting_date')->orderByDesc('id'), 'loans']);

        $openLoans = $group->openVicobaLoans()->with('repayments')->get();
        $openBalance = (float) $openLoans->sum('balance');

        return view('vicoba.show', [
            'group' => $group,
            'availableClients' => Client::whereNotIn('id', $group->members->modelKeys())->orderBy('first_name')->get(),
            'loanBalances' => $openLoans->groupBy('member_id')->map(fn ($loans) => (float) $loans->sum('balance')),
            'openBalance' => $openBalance,
            'lateRatio' => $openBalance > 0 ? round($openLoans->filter(fn ($loan) => $loan->arrears > 0)->sum('balance') / $openBalance * 100, 1) : null,
            'savedMonthly' => $this->monthly($group->meetings, 'meeting_date', 'shares_collected'),
            'repaidMonthly' => $this->monthly($group->meetings, 'meeting_date', 'loan_repayments_collected'),
            'readiness' => $readiness->assess($group),
            'kept' => VicobaMember::withHistory($group),
        ]);
    }

    public function memberStore(Request $request, Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $request->validate([
            'client_id' => ['required', Tenant::exists('clients')],
            'role' => ['nullable', Rule::in(['Member', ...VicobaTerm::ROLES])],
        ]);

        $member = $this->attempt('client_id', fn () => VicobaRules::join($group, Client::findOrFail($request->integer('client_id'))));
        if ($request->filled('role')) {
            app(VicobaLeaders::class)->appoint($group, $member, $request->input('role'), today()->toImmutable());
        }

        return back()->with('success', 'Member added to '.$group->name.'.');
    }

    public function memberDestroy(Request $request, Group $group, VicobaMember $member)
    {
        if ($group->id !== $member->group_id) {
            abort(404);
        }

        if ($member->hasHistory()) {
            throw ValidationException::withMessages(['member' => 'This member already has meetings, savings, fines, a post or loans in the group, so they are kept. Use “Leaves the group” on the members page instead.']);
        }

        $member->delete();

        return back()->with('success', 'Member removed.');
    }

    public function meetingCreate(Request $request, Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $online = $request->filled('online') ? OnlineMeeting::of($request->user())->where('group_id', $group->id)->where('status', 'Ended')->with('people')->find($request->integer('online')) : null;

        return view('vicoba.meeting', [
            'online' => $online, 'cameOnline' => $online ? $online->people->whereNotNull('joined_at')->pluck('client_id')->filter()->all() : [],
            'institution' => $this->institution(),
            'group' => $group->load(['members' => fn ($query) => $query->wherePivot('is_active', true)]),
            'openLoans' => VicobaLoan::where('group_id', $group->id)->where('status', 'Open')->with('repayments')->orderBy('id')->get()->groupBy('member_id'),
            'openFines' => VicobaFine::where('group_id', $group->id)->where('status', 'Open')->get()->groupBy('member_id')->map(fn ($fines) => $fines->sum(fn (VicobaFine $fine) => $fine->owed())),
            'requests' => VicobaLoanRequest::where('group_id', $group->id)->where('status', 'Approved')->orderBy('id')->get()->groupBy('member_id')->map->first(),
        ]);
    }

    public function meetingStore(Request $request, Group $group, VicobaMeetings $meetings, VicobaNotices $notices): RedirectResponse|JsonResponse
    {
        abort_unless($group->is_vicoba, 404);

        $data = $request->validate([
            'meeting_date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string'],
            'items' => ['nullable', 'array'],
            'items.*' => ['array'],
            'items.*.shares' => ['nullable', 'integer'],
            'items.*.social_fund' => ['nullable', 'numeric'],
            'items.*.fine' => ['nullable', 'numeric'],
            'items.*.loan_repayment' => ['nullable', 'numeric'],
            'items.*.loan_disbursed' => ['nullable', 'numeric'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
            'items.*.attendance' => ['nullable', Rule::in(VicobaAttendance::STATUSES)],
            'place' => ['nullable', 'string', 'max:255'],
            'agenda' => ['nullable', 'string', 'max:2000'],
            'minutes' => ['nullable', 'string', 'max:20000'],
            'cash_counted' => ['nullable', 'numeric', 'min:0'],
            'device_key' => ['nullable', 'string', 'max:60'],
        ]);

        // A phone that recorded without internet may send the same meeting again when it does not hear the answer.
        if (filled($data['device_key'] ?? null) && ($saved = $group->meetings()->where('device_key', $data['device_key'])->first())) {
            return $request->expectsJson() ? response()->json(['saved' => true, 'again' => true, 'url' => route('vicoba.meetings.show', $saved)]) : redirect()->route('vicoba.meetings.show', $saved);
        }

        try {
            $meeting = $meetings->record($group, CarbonImmutable::parse($data['meeting_date']), $data['items'] ?? [], $data['notes'] ?? null, $request->boolean('auto_fine_absent'), Auth::id(), $data);
        } catch (ClosedPeriodException $e) {
            throw $e;
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['items' => $e->getMessage()]);
        }

        $notices->afterMeeting($meeting);
        if ($request->expectsJson()) {
            return response()->json(['saved' => true, 'url' => route('vicoba.meetings.show', $meeting)]);
        }

        return redirect()->route('vicoba.meetings.show', $meeting)->with('success', 'Meeting '.$meeting->meeting_no.' recorded (cash in TZS '.number_format($meeting->cash_in).', out TZS '.number_format($meeting->cash_out).').');
    }

    public function meetingReverse(Request $request, VicobaMeeting $meeting, VicobaMeetings $meetings): RedirectResponse
    {
        $data = $request->validate(['reversal_reason' => ['required', 'string', 'min:5', 'max:255']]);

        try {
            $meetings->reverse($meeting, $data['reversal_reason'], Auth::id());
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'Meeting '.$meeting->meeting_no.' was reversed. Record it again with the right figures.');
    }

    public function meetingClose(Request $request, VicobaMeeting $meeting)
    {
        if ($meeting->status !== 'Open') {
            return back()->with('error', 'Meeting already closed.');
        }

        $meeting->update(['status' => 'Closed', 'closed_at' => now()]);

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'UPDATE', 'entity_type' => 'VicobaMeeting',
            'entity_id' => $meeting->id, 'entity_code' => $meeting->meeting_no,
            'summary' => 'Closed VICOBA meeting '.$meeting->meeting_no,
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $meeting->institution_id,
        ]);

        return back()->with('success', 'Meeting '.$meeting->meeting_no.' closed.');
    }

    public function passbook(Request $request, VicobaMember $member, VicobaPassbook $passbook): View
    {
        abort_unless($member->group?->is_vicoba, 404);
        $member->load(['group', 'client']);

        return view('vicoba.passbook', [
            'institution' => $member->group->institution ?? $this->institution(),
            'member' => $member,
            'book' => $passbook->of($member, $request->integer('cycle') ?: null),
            'price' => app(VicobaMoney::class)->price($member->group),
        ]);
    }

    public function fund(Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $ledger = $group->fundLedger()->with(['member.client', 'meeting'])->reorder()->latest('id');
        $shown = (clone $ledger)->withoutGlobalScope('not_reversed')->with('undoer');

        if (request()->query('view') === 'csv') {
            $rows = $ledger->get()->map(fn ($t) => [
                $t->happened_on->format('d/m/Y'),
                $t->meeting?->meeting_no ?? '—',
                $t->member?->client?->full_name ?? '—',
                str_replace('_', ' ', $t->type),
                $t->direction === 'in' ? number_format($t->amount, 2) : '',
                $t->direction === 'out' ? number_format($t->amount, 2) : '',
                $t->note ?? '',
            ])->toArray();

            return $this->csvExport(
                ['Date', 'Meeting', 'Member', 'Type', 'In (TZS)', 'Out (TZS)', 'Note'],
                $rows, 'VICOBA_'.$group->code.'_FundLedger.csv');
        }

        return view('vicoba.fund', [
            'institution' => $group->institution ?? $this->institution(),
            'group' => $group,
            'entries' => request()->query('view') === 'print' ? $ledger->get() : $shown->listing(),
            'entryCount' => $group->fundLedger()->count(),
            'moneyIn' => (float) $group->fundLedger()->where('direction', 'in')->sum('amount'),
            'moneyOut' => (float) $group->fundLedger()->where('direction', 'out')->sum('amount'),
        ]);
    }

    public function report(Request $request, Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $cycle = min(max(1, $request->integer('cycle', $group->cycle_number)), $group->cycle_number);
        $group->load([
            'vicobaMembers.client',
            'meetings' => fn ($query) => $query->where('cycle_number', $cycle),
            'openVicobaLoans.member.client',
            'loans',
        ]);

        $memberRows = $group->vicobaMembers->map(function ($m) {
            $openLoans = $m->loans()->where('status', 'Open')->with('repayments')->get();

            return [
                'member' => $m,
                'name' => $m->client?->full_name ?? '—',
                'member_no' => $m->member_no ?? '—',
                'shares' => (float) $m->share_capital,
                'social' => (float) $m->social_fund,
                'principal' => (float) $m->loans()->sum('principal'),
                'repaid' => round((float) $m->loanRepayments()->sum('amount'), 2),
                'open_loans' => $openLoans,
                'open_balance' => round($openLoans->sum('balance'), 2),
                'arrears' => round($openLoans->sum(fn ($l) => $l->arrears), 2),
            ];
        });

        $summary = [
            'members' => $group->vicobaMembers->count(),
            'active_members' => $group->vicobaMembers->whereNotNull('id')->filter(fn ($m) => (bool) $m->is_active)->count(),
            'meetings' => $group->meetings->count(),
            'open_meetings' => $group->meetings->where('status', 'Open')->count(),
            'cash_in' => $group->meetings->sum('cash_in'),
            'cash_out' => $group->meetings->sum('cash_out'),
            'shares' => $group->meetings->sum('shares_collected'),
            'social' => $group->meetings->sum('social_fund_collected'),
            'fines' => $group->meetings->sum('fines_collected'),
            'repayments' => $group->meetings->sum('loan_repayments_collected'),
            'disbursed' => $group->meetings->sum('loans_disbursed'),
            'loan_fund' => (float) $group->loan_fund,
            'social_fund' => (float) $group->social_fund,
            'member_shares' => (float) $group->membersShareCapital,
            'open_loans' => $group->openVicobaLoans->count(),
            'open_balance' => round($group->openVicobaLoans->sum('balance'), 2),
            'arrears' => round($group->openVicobaLoans->sum(fn ($l) => $l->arrears), 2),
        ];

        $data = [
            'institution' => $group->institution ?? $this->institution(),
            'group' => $group,
            'memberRows' => $memberRows,
            'summary' => $summary,
            'view' => $request->query('view', 'page'),
            'cycle' => $cycle,
        ];

        if ($request->query('view') === 'pdf') {
            return PdfPaper::show('vicoba.report_pdf', $data, 'VICOBA_'.$group->code.'_CycleReport.pdf', 'landscape');
        }

        return view('vicoba.report', $data);
    }

    /** What every member would get if the cycle ended now, and what stands in the way. */
    public function shareOut(Group $group, VicobaShareOuts $shareOuts): View
    {
        abort_unless($group->is_vicoba, 404);

        $shareSocial = request()->has('social') ? request()->query('social') === 'share' : $group->config['social_at_end'] === 'share';
        $end = app(VicobaLoans::class)->cycleEnd($group);

        return view('vicoba.shareout', ['group' => $group, 'plan' => $shareOuts->preview($group, $shareSocial), 'shareSocial' => $shareSocial, 'end' => $end, 'isEarly' => today()->lt($end->subMonth()), 'past' => $group->shareOuts()->with('lines')->latest('id')->get()]);
    }

    public function shareOutExecute(Request $request, Group $group, VicobaShareOuts $shareOuts): RedirectResponse
    {
        abort_unless($group->is_vicoba, 404);

        $done = $this->attempt('cycle', fn () => $shareOuts->execute($group, $request->boolean('take_debts'), Auth::id(), $request->input('social') === 'share', $request->boolean('early')));

        return redirect()->route('vicoba.shareout', $group)->with('success', 'Cycle '.$done->cycle_number.' closed. Share-out '.$done->share_out_no.' paid TZS '.number_format((float) $done->paid).' to the members.');
    }

    public function cycleStart(Request $request, Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }
        if ($group->cycle_status === 'Active') {
            return back()->with('error', 'Cycle is already active.');
        }

        $config = $group->config;
        $group->update([
            'cycle_number' => $group->cycle_number + 1,
            'cycle_status' => 'Active',
            'cycle_started_at' => today(),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'UPDATE', 'entity_type' => 'VicobaCycle',
            'entity_id' => $group->id, 'entity_code' => $group->code,
            'summary' => 'Started VICOBA cycle '.$group->cycle_number.' for '.$group->name,
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $group->institution_id,
        ]);

        return back()->with('success', 'Cycle '.$group->cycle_number.' started.');
    }

    /** Two groups with one name are mixed up at the bank, at the council and by their own members. */
    private function nameOnce(?Group $group = null): Unique
    {
        return Tenant::unique('groups', 'name')->where('is_vicoba', true)->ignore($group);
    }

    /**
     * Run a change of a group's money, and show a broken rule beside its field.
     *
     * @template T
     *
     * @param  callable(): T  $do
     * @return T
     */
    private function attempt(string $field, callable $do): mixed
    {
        try {
            return $do();
        } catch (ClosedPeriodException $e) {
            throw $e;
        } catch (\DomainException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    protected function csvExport(array $headers, array $rows, string $filename)
    {
        $output = "\xEF\xBB\xBF";
        $output .= implode(',', array_map(fn ($h) => $this->csvCell($h), $headers))."\n";
        foreach ($rows as $row) {
            $output .= implode(',', array_map(fn ($c) => $this->csvCell((string) $c), $row))."\n";
        }

        return response($output)->withHeaders([
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    protected function csvCell(string $value): string
    {
        $value = str_replace(["\r", "\n"], ' ', $value);
        if (str_contains($value, ',') || str_contains($value, '"')) {
            $value = '"'.str_replace('"', '""', $value).'"';
        }

        return $value;
    }
}
