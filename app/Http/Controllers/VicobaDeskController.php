<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Group;
use App\Models\VicobaAttendance;
use App\Models\VicobaFine;
use App\Models\VicobaFundLedger;
use App\Models\VicobaLoan;
use App\Models\VicobaLoanRequest;
use App\Models\VicobaMeeting;
use App\Models\VicobaMeetingItem;
use App\Models\VicobaMember;
use App\Models\VicobaShareMove;
use App\Models\VicobaShareOut;
use App\Models\VicobaTerm;
use App\Models\VicobaTransfer;
use App\Services\ListCards;
use App\Services\PdfPaper;
use App\Services\SubscriptionService;
use App\Services\VicobaLoans;
use App\Services\VicobaMoney;
use App\Services\VicobaNotices;
use App\Services\VicobaPapers;
use App\Services\VicobaReports;
use App\Services\VicobaShareOuts;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** The pages of the VICOBA app that look over every group, or over the one that was chosen at the top. */
class VicobaDeskController extends Controller
{
    /** @return array{groups: Collection<int, Group>, chosen: ?Group, ids: list<int>} */
    private function scope(Request $request): array
    {
        $groups = Group::where('is_vicoba', true)->orderBy('name')->get();
        $chosen = $groups->count() === 1 ? $groups->first() : $groups->firstWhere('id', $request->integer('group'));

        return ['groups' => $groups, 'chosen' => $chosen, 'ids' => $chosen ? [$chosen->id] : $groups->modelKeys()];
    }

    public function groups(Request $request): View
    {
        $groups = Group::where('is_vicoba', true)->with('branch')
            ->withCount(['vicobaMembers as members_count' => fn (Builder $query) => $query->where('is_active', true), 'meetings'])
            ->withSum('vicobaMembers as shares_total', 'share_capital')->withSum('openVicobaLoans as owed_total', 'balance')->withMax('meetings as last_meeting', 'meeting_date')
            ->searched($request->query('q'))
            ->orderBy('name')->listing(search: false);

        return view('vicoba.groups', ['cards' => app(ListCards::class)->vicobaGroups(Group::where('is_vicoba', true)->pluck('id')->all()), 'groups' => $groups]);
    }

    public function members(Request $request): View
    {
        $scope = $this->scope($request);
        $members = VicobaMember::whereIn('group_id', $scope['ids'])->with(['client', 'group'])
            ->withSum(['loans as owed' => fn (Builder $query) => $query->where('status', 'Open')], 'balance')
            ->searched($request->query('q'))
            ->when($request->query('status') === 'left', fn (Builder $query) => $query->where('is_active', false), fn (Builder $query) => $query->when($request->query('status') !== 'all', fn (Builder $active) => $active->where('is_active', true)))
            ->orderBy('group_id')->orderBy('member_no')->listing(search: false);
        $all = VicobaMember::whereIn('group_id', $scope['ids']);

        return view('vicoba.members', $scope + ['members' => $members, 'prices' => $scope['groups']->whereIn('id', $members->pluck('group_id')->unique())->mapWithKeys(fn (Group $group) => [$group->id => app(VicobaMoney::class)->price($group)]), 'counts' => [
            'active' => (clone $all)->where('is_active', true)->count(), 'left' => (clone $all)->where('is_active', false)->count(),
            'women' => (clone $all)->where('is_active', true)->whereHas('client', fn (Builder $query) => $query->where('gender', 'Female'))->count(),
            'shares' => (float) (clone $all)->sum('share_capital'),
        ]]);
    }

    public function addMembers(Group $group, SubscriptionService $plans): View
    {
        abort_unless($group->is_vicoba, 404);
        $institution = Tenant::institution();

        return view('vicoba.members_add', [
            'group' => $group, 'count' => $group->vicobaMembers()->where('is_active', true)->count(),
            'room' => $institution && $institution->limit('clients_limit') < PHP_INT_MAX ? max(0, $institution->limit('clients_limit') - $plans->usage($institution)['clients_limit']) : null,
            'clients' => Client::where('is_active', true)->whereNotIn('id', $group->vicobaMembers()->select('client_id'))->orderBy('first_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'client_no']),
        ]);
    }

    public function leaders(Request $request): View
    {
        $scope = $this->scope($request);
        $terms = VicobaTerm::whereIn('group_id', $scope['ids'])->with(['member.client', 'group'])->orderByDesc('started_on')->orderByDesc('id')->get();

        return view('vicoba.leaders', $scope + ['cards' => app(ListCards::class)->vicobaLeaders($scope['ids']), 'now' => $terms->whereNull('ended_on')->sortBy(fn (VicobaTerm $term) => [$term->group->name, array_search($term->role, VicobaTerm::ROLES, true)])->values(),
            'before' => $terms->whereNotNull('ended_on')->take(50)->values(), 'members' => $this->people($scope['ids'])]);
    }

    public function meetings(Request $request): View
    {
        $scope = $this->scope($request);
        $meetings = VicobaMeeting::whereIn('group_id', $scope['ids'])->with('group')->withCount(['attendance as came' => fn (Builder $query) => $query->whereIn('status', ['Present', 'Late']), 'attendance as listed'])
            ->orderByDesc('meeting_date')->orderByDesc('id')->listing();
        $next = $scope['groups']->whereIn('id', $scope['ids'])->where('cycle_status', 'Active')->map(fn (Group $group) => ['group' => $group, 'day' => $group->nextMeeting()])->sortBy('day')->values();

        return view('vicoba.meetings', $scope + ['cards' => app(ListCards::class)->vicobaMeetings($scope['ids']), 'meetings' => $meetings, 'next' => $next, 'tells' => collect([VicobaNotices::RECEIPTS, VicobaNotices::REMINDERS])->mapWithKeys(fn (string $one) => [$one => Tenant::currentId() && VicobaNotices::isOn(Tenant::currentId(), $one)])]);
    }

    public function meeting(VicobaMeeting $meeting): View
    {
        abort_unless($meeting->group?->is_vicoba, 404);
        $meeting->load(['group.institution', 'items.member.client', 'attendance.member.client', 'opener']);

        return view('vicoba.meeting_show', [
            'meeting' => $meeting, 'group' => $meeting->group, 'isLast' => (int) $meeting->group->meetings()->max('id') === $meeting->id,
            'items' => $meeting->items->keyBy('member_id'), 'attendance' => $meeting->attendance->keyBy('member_id'),
            'fines' => VicobaFine::where('meeting_id', $meeting->id)->with('member.client')->get(),
        ]);
    }

    public function attendance(Request $request): View
    {
        $scope = $this->scope($request);
        $since = CarbonImmutable::today()->subMonths(min(24, max(1, $request->integer('months', 3))));
        $meetings = VicobaMeeting::whereIn('group_id', $scope['ids'])->whereDate('meeting_date', '>=', $since)->whereHas('attendance')->pluck('id');
        $marks = VicobaAttendance::whereIn('meeting_id', $meetings)->get();
        $rows = $this->people($scope['ids'])->map(function (VicobaMember $member) use ($marks): array {
            $own = $marks->where('member_id', $member->id)->countBy('status');

            return ['member' => $member, 'marks' => $own, 'rate' => $own->sum() > 0 ? round(($own->get('Present', 0) + $own->get('Late', 0)) / $own->sum() * 100) : null];
        })->sortBy(fn (array $row) => $row['rate'] ?? 101)->values();

        return view('vicoba.attendance', $scope + ['rows' => $rows, 'totals' => $marks->countBy('status'), 'held' => $meetings->count(), 'since' => $since]);
    }

    public function shares(Request $request): View
    {
        $scope = $this->scope($request);
        $members = VicobaMember::whereIn('group_id', $scope['ids'])->where(fn (Builder $query) => $query->where('is_active', true)->orWhere('share_capital', '>', 0))->with(['client', 'group'])->orderByDesc('share_capital')->get();
        $total = (float) $members->sum('share_capital');
        $bought = VicobaMeetingItem::whereHas('meeting', fn (Builder $query) => $query->whereIn('group_id', $scope['ids'])->whereDate('meeting_date', '>=', now()->startOfMonth()->subMonths(5)))->where('share_amount', '>', 0)->with('meeting:id,meeting_date')->get();
        $months = collect(range(5, 0))->mapWithKeys(function (int $ago) use ($bought): array {
            $month = now()->startOfMonth()->subMonths($ago);

            return [$month->format('M') => (float) $bought->filter(fn ($item) => $item->meeting->meeting_date->isSameMonth($month))->sum('share_amount')];
        });

        return view('vicoba.shares', $scope + [
            'members' => $members, 'total' => $total, 'months' => $months, 'price' => $scope['chosen'] ? app(VicobaMoney::class)->price($scope['chosen']) : 1.0,
            'moves' => VicobaShareMove::whereIn('group_id', $scope['ids'])->with(['member.client', 'receiver.client', 'group'])->latest('id')->limit(30)->get(),
            'worth' => $scope['groups']->whereIn('id', $scope['ids'])->where('cycle_status', 'Active')->mapWithKeys(fn (Group $group) => [$group->id => app(VicobaShareOuts::class)->preview($group)['per']]),
        ]);
    }

    public function loans(Request $request): View
    {
        $scope = $this->scope($request);
        $tab = in_array($request->query('show'), ['requests', 'open', 'late', 'closed'], true) ? $request->query('show') : 'open';
        $open = VicobaLoan::whereIn('group_id', $scope['ids'])->where('status', 'Open')->with(['member.client', 'group', 'repayments'])->orderBy('due_at')->get();
        $late = $open->filter(fn (VicobaLoan $loan) => $loan->arrears > 0)->values();

        $first = $scope['chosen'] ?? $scope['groups']->first();

        return view('vicoba.loans', $scope + [
            'ends' => $first ? app(VicobaLoans::class)->cycleEnd($first) : null,
            'tab' => $tab, 'open' => $open, 'late' => $late, 'people' => $this->people($scope['ids']),
            'requests' => VicobaLoanRequest::whereIn('group_id', $scope['ids'])->with(['member.client', 'group', 'decider'])->orderByRaw("case status when 'Waiting' then 0 when 'Approved' then 1 else 2 end")->latest('id')->limit(60)->get(),
            'closed' => $tab === 'closed' ? VicobaLoan::whereIn('group_id', $scope['ids'])->where('status', '!=', 'Open')->with(['member.client', 'group'])->latest('closed_at')->listing() : null,
        ]);
    }

    public function loan(VicobaLoan $loan): View
    {
        abort_unless($loan->group?->is_vicoba, 404);
        $loan->load(['member.client', 'group', 'repayments.meeting']);

        return view('vicoba.loan', ['loan' => $loan, 'group' => $loan->group, 'guarantors' => VicobaMember::whereIn('id', $loan->guarantors ?? [])->with('client')->get()]);
    }

    public function fines(Request $request): View
    {
        $scope = $this->scope($request);
        $fines = VicobaFine::whereIn('group_id', $scope['ids'])->with(['member.client', 'group', 'meeting']);

        return view('vicoba.fines', $scope + [
            'fines' => (clone $fines)->when($request->query('show') !== 'all', fn (Builder $query) => $query->where('status', 'Open'))->latest('fined_on')->latest('id')->listing(),
            'owed' => (float) (clone $fines)->where('status', 'Open')->get()->sum(fn (VicobaFine $fine) => $fine->owed()), 'open' => (clone $fines)->where('status', 'Open')->count(),
            'paid' => (float) VicobaFundLedger::whereIn('group_id', $scope['ids'])->where('type', 'Fine')->sum('amount'),
            'waived' => (float) (clone $fines)->where('status', 'Waived')->get()->sum(fn (VicobaFine $fine) => $fine->amount - $fine->paid), 'people' => $this->people($scope['ids']),
        ]);
    }

    public function social(Request $request): View
    {
        $scope = $this->scope($request);
        $ledger = VicobaFundLedger::whereIn('group_id', $scope['ids'])->where('fund', 'social_fund');

        return view('vicoba.social', $scope + [
            'held' => (float) $scope['groups']->whereIn('id', $scope['ids'])->sum('social_fund'),
            'given' => (float) (clone $ledger)->where('type', 'Social_Fund_Out')->sum('amount'), 'brought' => (float) (clone $ledger)->where('type', 'Social_Fund')->sum('amount'),
            'lent' => (float) VicobaLoan::whereIn('group_id', $scope['ids'])->where('status', 'Open')->where('fund', 'social_fund')->sum('balance'),
            'helped' => (clone $ledger)->where('type', 'Social_Fund_Out')->distinct()->count('member_id'),
            'byReason' => (clone $ledger)->where('type', 'Social_Fund_Out')->get()->groupBy(fn (VicobaFundLedger $row) => $row->category ?? 'Other need')->map(fn ($rows) => (float) $rows->sum('amount'))->sortDesc(),
            'payouts' => (clone $ledger)->where('type', 'Social_Fund_Out')->with(['member.client', 'group'])->latest('happened_on')->latest('id')->listing(), 'people' => $this->people($scope['ids']),
        ]);
    }

    public function box(Request $request): View
    {
        $scope = $this->scope($request);

        return view('vicoba.box', $scope + [
            'held' => $scope['groups']->whereIn('id', $scope['ids'])->values(),
            'transfers' => VicobaTransfer::whereIn('group_id', $scope['ids'])->with('group')->latest('moved_on')->latest('id')->listing(),
            'counts' => VicobaMeeting::whereIn('group_id', $scope['ids'])->whereNotNull('cash_counted')->with('group')->orderByDesc('meeting_date')->orderByDesc('id')->limit(12)->get(),
        ]);
    }

    public function money(Request $request): View
    {
        $scope = $this->scope($request);
        $rows = VicobaFundLedger::whereIn('group_id', $scope['ids'])->where('type', 'Adjustment');

        return view('vicoba.money', $scope + [
            'in' => (float) (clone $rows)->where('direction', 'in')->sum('amount'), 'out' => (float) (clone $rows)->where('direction', 'out')->sum('amount'),
            'borrowed' => (float) $scope['groups']->whereIn('id', $scope['ids'])->sum('borrowed'),
            'costs' => (clone $rows)->where('direction', 'out')->whereNotIn('category', VicobaMoney::BORROWING)->get()->groupBy(fn (VicobaFundLedger $row) => $row->category ?? 'Other money out')->map(fn ($part) => (float) $part->sum('amount'))->sortDesc(),
            'entries' => (clone $rows)->with('group')->latest('happened_on')->latest('id')->listing(),
        ]);
    }

    public function shareOuts(Request $request, VicobaShareOuts $service): View
    {
        $scope = $this->scope($request);

        return view('vicoba.share_outs', $scope + ['cards' => app(ListCards::class)->vicobaShareOuts($scope['ids']),
            'running' => $scope['groups']->whereIn('id', $scope['ids'])->where('cycle_status', 'Active')->map(fn (Group $group) => ['group' => $group, 'plan' => $service->preview($group),
                'ends' => ($group->cycle_started_at ?? $group->created_at)->toImmutable()->addMonths((int) $group->config['cycle_months'])])->values(),
            'ended' => $scope['groups']->whereIn('id', $scope['ids'])->where('cycle_status', '!=', 'Active')->values(),
            'past' => VicobaShareOut::whereIn('group_id', $scope['ids'])->with('group')->withCount('lines')->latest('shared_on')->latest('id')->listing(),
        ]);
    }

    public function papers(Request $request, VicobaPapers $papers): View
    {
        $scope = $this->scope($request);
        $group = $scope['chosen'] ?? $scope['groups']->first();

        return view('vicoba.papers', $scope + ['group' => $group, 'sections' => $group ? $papers->constitution($group) : [], 'checks' => $group ? $papers->registration($group) : [], 'unsigned' => $group ? $group->vicobaMembers()->with('client')->where('is_active', true)->whereHas('client', fn (Builder $query) => $query->whereNull('consent_shared')->orWhere('consent_shared', false))->orderBy('member_no')->get() : collect()]);
    }

    /** A paper ready to print: the constitution, the resolution (Form No. 1) or the application (Form No. 2). */
    public function paper(Group $group, string $paper, VicobaPapers $papers): View
    {
        abort_unless($group->is_vicoba && in_array($paper, ['constitution', 'resolution', 'application', 'consent'], true), 404);

        return view('vicoba.paper', ['group' => $group, 'paper' => $paper, 'sections' => $papers->constitution($group), 'members' => $group->vicobaMembers()->with('client')->where('is_active', true)->orderBy('member_no')->get()]);
    }

    public function quarter(Request $request, VicobaReports $reports): View|Response
    {
        $scope = $this->scope($request);
        $group = $scope['chosen'] ?? $scope['groups']->first();
        $start = preg_match('/^(20\d{2})-([1-4])$/', (string) $request->query('quarter'), $asked)
            ? CarbonImmutable::create((int) $asked[1], $asked[2] * 3 - 2, 1) : CarbonImmutable::today()->startOfQuarter();
        $data = $scope + ['group' => $group, 'start' => $start, 'report' => $group ? $reports->quarter($group, $start) : null];

        if ($group && $request->query('view') === 'pdf') {
            return PdfPaper::show('vicoba.quarter_pdf', $data, 'VICOBA_'.$group->code.'_'.$start->year.'_Q'.$start->quarter.'.pdf');
        }

        return view('vicoba.quarter', $data);
    }

    public function start(Group $group): View
    {
        abort_unless($group->is_vicoba, 404);

        return view('vicoba.start', ['group' => $group, 'members' => $group->vicobaMembers()->with('client')->where('is_active', true)->orderBy('member_no')->get(),
            'isOpen' => ! $group->fundLedger()->exists() && ! $group->meetings()->exists() && (float) $group->loan_fund === 0.0 && (float) $group->social_fund === 0.0]);
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, VicobaMember> Active members, by group and name.
     */
    private function people(array $ids): Collection
    {
        return VicobaMember::whereIn('group_id', $ids)->where('is_active', true)->with(['client', 'group'])->get()->sortBy(fn (VicobaMember $member) => $member->group->name.' '.$member->name)->values();
    }
}
