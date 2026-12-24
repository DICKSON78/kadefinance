<?php

namespace App\Http\Controllers;

use App\Exceptions\ClosedPeriodException;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Group;
use App\Models\VicobaFundLedger;
use App\Models\VicobaLoan;
use App\Models\VicobaMeeting;
use App\Models\VicobaMember;
use App\Services\GroupReadiness;
use App\Services\JournalPoster;
use App\Services\VicobaMeetings;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

        // An entry belongs to the day of its meeting, which may be typed in later.
        $since = now()->startOfMonth()->subMonths(5);
        $entries = VicobaFundLedger::whereIn('group_id', $groups->modelKeys())
            ->where(fn ($query) => $query->where('created_at', '>=', $since)->orWhereHas('meeting', fn ($meeting) => $meeting->whereDate('meeting_date', '>=', $since)))
            ->with('meeting:id,meeting_date')->get(['meeting_id', 'created_at', 'direction', 'amount'])
            ->each(fn ($entry) => $entry->happened_on = $entry->meeting?->meeting_date ?? $entry->created_at);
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

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'center_id' => ['nullable', Tenant::exists('centers')],
            'share_value' => ['required', 'numeric', 'min:100'],
            'social_fund_amount' => ['required', 'numeric', 'min:0'],
            'fine_amount' => ['nullable', 'numeric', 'min:0'],
            'max_loan_multiple' => ['nullable', 'numeric', 'min:1'],
            'interest_rate' => ['nullable', 'numeric', 'min:0'],
            'cycle_months' => ['nullable', 'integer', 'min:1'],
            'cycle_weeks' => ['nullable', 'integer', 'min:1'],
            'meeting_day' => ['nullable', 'string', 'max:20'],
        ]);

        $seq = str_pad(Group::where('is_vicoba', true)->count() + 1, 3, '0', STR_PAD_LEFT);

        $group = Group::create([
            'name' => $data['name'],
            'code' => 'VG-'.$seq,
            'description' => $data['description'] ?? 'VICOBA group',
            'institution_id' => Tenant::idForCreate(),
            'branch_id' => $data['branch_id'] ?? null,
            'center_id' => $data['center_id'] ?? null,
            'is_vicoba' => true,
            'is_active' => true,
            'loan_fund' => 0,
            'social_fund' => 0,
            'vicoba_config' => [
                'share_value' => $data['share_value'],
                'social_fund_amount' => $data['social_fund_amount'],
                'fine_amount' => $data['fine_amount'] ?? 0,
                'max_loan_multiple' => $data['max_loan_multiple'] ?? 3,
                'interest_rate' => $data['interest_rate'] ?? 10,
                'cycle_months' => $data['cycle_months'] ?? 12,
                'cycle_weeks' => $data['cycle_weeks'] ?? 52,
                'meeting_day' => $data['meeting_day'] ?? 'Saturday',
            ],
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

        return redirect()->route('vicoba.show', $group->id)->with('success', 'VICOBA group created ('.$group->code.'). Add members to begin.');
    }

    /** The name and the rules are separate forms, so a form changes only what it sent. */
    public function update(Request $request, Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $rules = [
            'share_value' => ['sometimes', 'required', 'numeric', 'min:100'],
            'social_fund_amount' => ['sometimes', 'required', 'numeric', 'min:0'],
            'fine_amount' => ['nullable', 'numeric', 'min:0'],
            'max_loan_multiple' => ['nullable', 'numeric', 'min:1'],
            'interest_rate' => ['nullable', 'numeric', 'min:0'],
            'cycle_months' => ['nullable', 'integer', 'min:1'],
            'cycle_weeks' => ['nullable', 'integer', 'min:1'],
            'meeting_day' => ['nullable', 'string', 'max:20'],
        ];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'center_id' => ['nullable', Tenant::exists('centers')],
            ...$rules,
        ]);

        $group->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? $group->description,
            'branch_id' => $data['branch_id'] ?? null,
            'center_id' => $data['center_id'] ?? null,
            'vicoba_config' => array_merge($group->config, array_filter(array_intersect_key($data, $rules), fn ($value) => $value !== null)),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'UPDATE', 'entity_type' => 'VicobaGroup',
            'entity_id' => $group->id, 'entity_code' => $group->code,
            'summary' => 'Updated VICOBA group '.$group->name,
            'new_values' => ['name' => $group->name],
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $group->institution_id,
        ]);

        return redirect()->route('vicoba.show', $group->id)->with('success', 'Group settings updated.');
    }

    public function edit(Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        return view('vicoba.edit', [
            'institution' => $this->institution(),
            'group' => $group->load('branch', 'center'),
        ]);
    }

    public function memberUpdate(Request $request, Group $group, VicobaMember $member)
    {
        if (! $group->is_vicoba || $group->id !== $member->group_id) {
            abort(404);
        }

        $data = $request->validate([
            'role' => ['nullable', 'string', 'max:40'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($data['role'] ?? null) {
            $member->role = $data['role'];
        }
        if ($request->has('is_active')) {
            $member->is_active = (bool) $request->boolean('is_active');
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
        ]);
    }

    public function memberStore(Request $request, Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $request->validate([
            'client_id' => ['required', Tenant::exists('clients')],
            'role' => ['nullable', 'string', 'max:40'],
        ]);

        if ($group->members()->where('client_id', $request->input('client_id'))->exists()) {
            throw ValidationException::withMessages(['client_id' => 'This client is already a member of the group.']);
        }

        $seq = str_pad($group->members()->count() + 1, 2, '0', STR_PAD_LEFT);

        $group->members()->attach($request->input('client_id'), [
            'role' => $request->input('role') ?? 'Member',
            'member_no' => 'MB-'.$group->code.'-'.$seq,
            'share_capital' => 0,
            'social_fund' => 0,
            'joined_at' => today(),
            'institution_id' => $group->institution_id,
        ]);

        return back()->with('success', 'Member added to '.$group->name.'.');
    }

    public function memberDestroy(Request $request, Group $group, VicobaMember $member)
    {
        if ($group->id !== $member->group_id) {
            abort(404);
        }

        if ($member->hasHistory()) {
            throw ValidationException::withMessages(['member' => 'This member already has meetings, savings or loans in the group, so they are kept. Make them inactive instead.']);
        }

        $member->delete();

        return back()->with('success', 'Member removed.');
    }

    public function meetingCreate(Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        return view('vicoba.meeting', [
            'institution' => $this->institution(),
            'group' => $group->load(['members' => fn ($query) => $query->wherePivot('is_active', true)]),
            'openLoans' => VicobaLoan::where('group_id', $group->id)->where('status', 'Open')->with('repayments')->orderBy('id')->get()->groupBy('member_id'),
        ]);
    }

    public function meetingStore(Request $request, Group $group, VicobaMeetings $meetings): RedirectResponse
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
        ]);

        try {
            $meeting = $meetings->record($group, CarbonImmutable::parse($data['meeting_date']), $data['items'] ?? [], $data['notes'] ?? null, $request->boolean('auto_fine_absent'), Auth::id());
        } catch (ClosedPeriodException $e) {
            throw $e;
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['items' => $e->getMessage()]);
        }

        return redirect()->route('vicoba.show', $group->id)->with('success', 'Meeting '.$meeting->meeting_no.' recorded (cash in TZS '.number_format($meeting->cash_in).', out TZS '.number_format($meeting->cash_out).').');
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

    public function passbook(VicobaMember $member)
    {
        $member->load(['group', 'client', 'meetingItems.meeting']);

        return view('vicoba.passbook', [
            'institution' => $member->group->institution ?? $this->institution(),
            'member' => $member,
        ]);
    }

    public function certificate(Request $request, VicobaMember $member)
    {
        $member->load(['group', 'client']);
        $config = $member->group->config;
        $shares = $config['share_value'] > 0 ? (int) ($member->share_capital / $config['share_value']) : 0;

        $data = [
            'institution' => $member->group->institution ?? $this->institution(),
            'member' => $member,
            'shares' => $shares,
            'certNo' => 'SC-'.$member->group->code.'-'.str_pad($member->id, 3, '0', STR_PAD_LEFT),
        ];

        if ($request->query('view') === 'pdf') {
            $html = view('vicoba.certificate', $data)->render();
            $dompdf = new Dompdf(['isRemoteEnabled' => true, 'defaultFont' => 'dejavu sans']);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            return response($dompdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="ShareCertificate_'.$member->member_no.'.pdf"',
            ]);
        }

        return view('vicoba.certificate', $data);
    }

    public function fund(Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $ledger = $group->fundLedger()->with(['member.client', 'meeting'])->reorder()->latest('id');

        if (request()->query('view') === 'csv') {
            $rows = $ledger->get()->map(fn ($t) => [
                $t->created_at->format('d/m/Y'),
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
            'entries' => request()->query('view') === 'print' ? $ledger->get() : $ledger->paginate(25)->withQueryString(),
            'entryCount' => $group->fundLedger()->count(),
            'moneyIn' => (float) $group->fundLedger()->where('direction', 'in')->sum('amount'),
            'moneyOut' => (float) $group->fundLedger()->where('direction', 'out')->sum('amount'),
        ]);
    }

    public function socialOut(Request $request, Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $data = $request->validate([
            'member_id' => ['required', Tenant::exists('group_members')],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $member = VicobaMember::where('id', $data['member_id'])->where('group_id', $group->id)->first();
        if (! $member) {
            throw ValidationException::withMessages(['member_id' => 'Member does not belong to this group.']);
        }

        $amount = round((float) $data['amount'], 2);
        if ($amount > (float) $group->social_fund) {
            throw ValidationException::withMessages(['amount' => sprintf('Group social fund balance is only TZS %s.', number_format($group->social_fund))]);
        }
        if ($amount > (float) $member->social_fund) {
            throw ValidationException::withMessages(['amount' => sprintf('%s social fund balance is only TZS %s.', $member->client?->full_name ?? 'Member', number_format($member->social_fund))]);
        }

        DB::transaction(function () use ($group, $member, $data, $amount) {
            $entry = VicobaFundLedger::create([
                'institution_id' => $group->institution_id, 'group_id' => $group->id,
                'meeting_id' => null, 'member_id' => $member->id,
                'client_id' => $member->client_id, 'type' => 'Social_Fund_Out',
                'direction' => 'out', 'amount' => $amount,
                'note' => $data['note'] ?? 'Social fund payout',
            ]);

            $group->decrement('social_fund', $amount);
            $member->decrement('social_fund', $amount);

            $journals = app(JournalPoster::class);
            $journals->post($journals->vicobaSocialPayout($entry, $group, Auth::id()));
        });

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'UPDATE', 'entity_type' => 'VicobaFundLedger',
            'entity_id' => $group->id, 'entity_code' => $group->code,
            'summary' => 'Social fund payout of TZS '.number_format($amount).' to '.($member->client?->full_name ?? 'member'),
            'new_values' => ['amount' => $amount, 'member' => $member->member_no],
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $group->institution_id,
        ]);

        return back()->with('success', 'Social fund payout recorded (TZS '.number_format($amount).').');
    }

    public function fundAdjust(Request $request, Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $data = $request->validate([
            'fund' => ['required', 'in:loan_fund,social_fund'],
            'direction' => ['required', 'in:in,out'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['required', 'string', 'max:255'],
        ]);

        $amount = round((float) $data['amount'], 2);
        $column = $data['fund'];

        if ($data['direction'] === 'out' && $amount > (float) $group->{$column}) {
            throw ValidationException::withMessages(['amount' => sprintf('%s balance is only TZS %s.', ucwords(str_replace('_', ' ', $column)), number_format($group->{$column}))]);
        }

        DB::transaction(function () use ($group, $data, $amount, $column) {
            $entry = VicobaFundLedger::create([
                'institution_id' => $group->institution_id, 'group_id' => $group->id,
                'meeting_id' => null, 'member_id' => null, 'client_id' => null,
                'type' => 'Adjustment', 'direction' => $data['direction'],
                'amount' => $amount, 'note' => $data['note'],
            ]);

            if ($data['direction'] === 'in') {
                $group->increment($column, $amount);
            } else {
                $group->decrement($column, $amount);
            }

            $journals = app(JournalPoster::class);
            $journals->post($journals->vicobaAdjustment($entry, $group, $column, Auth::id()));
        });

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'UPDATE', 'entity_type' => 'VicobaFundLedger',
            'entity_id' => $group->id, 'entity_code' => $group->code,
            'summary' => 'Fund adjustment '.$data['direction'].' TZS '.number_format($amount).' ('.$column.')',
            'new_values' => ['fund' => $column, 'direction' => $data['direction'], 'amount' => $amount],
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $group->institution_id,
        ]);

        return back()->with('success', 'Fund adjustment posted.');
    }

    public function report(Request $request, Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $group->load([
            'vicobaMembers.client',
            'meetings',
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
        ];

        if ($request->query('view') === 'pdf') {
            $html = view('vicoba.report', $data)->render();
            $dompdf = new Dompdf(['isRemoteEnabled' => true, 'defaultFont' => 'dejavu sans']);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();

            return response($dompdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="VICOBA_'.$group->code.'_CycleReport.pdf"',
            ]);
        }

        return view('vicoba.report', $data);
    }

    /**
     * Share-out preview: each member's accumulated share capital plus any
     * retained surplus, net of the group's unreturned internal-loan balance.
     */
    public function shareOut(Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $group->load('vicobaMembers.client');

        $members = $group->vicobaMembers->map(function ($m) {
            return [
                'member' => $m,
                'name' => $m->client?->full_name ?? '—',
                'member_no' => $m->member_no ?? '—',
                'shares' => (float) $m->share_capital,
                'social' => (float) $m->social_fund,
                'outstanding_loan' => (float) $m->loanBalance,
            ];
        });

        $totalShares = (float) $group->membersShareCapital;
        $surplus = max(0, (float) $group->loan_fund - $totalShares);
        $outstandingLoans = (float) $group->outstandingInternalLoans;

        return view('vicoba.shareout', [
            'institution' => $this->institution(),
            'group' => $group,
            'members' => $members,
            'totalShares' => $totalShares,
            'surplus' => $surplus,
            'outstandingLoans' => $outstandingLoans,
        ]);
    }

    public function shareOutExecute(Request $request, Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }
        if ($group->cycle_status !== 'Active') {
            throw ValidationException::withMessages(['cycle' => 'A share-out is already in progress or was completed.']);
        }

        $group->load('vicobaMembers.client');

        $outstandingLoans = (float) $group->outstandingInternalLoans;
        if ($outstandingLoans > 0) {
            throw ValidationException::withMessages(['cycle' => sprintf('Cannot close cycle: %s in internal loans are still outstanding. Collect repayments first.', number_format($outstandingLoans))]);
        }

        $institutionId = $group->institution_id;
        $totalShares = (float) $group->membersShareCapital;
        $surplus = max(0, (float) $group->loan_fund - $totalShares);

        $shareOutNo = 'SO-'.$group->code.'-'.str_pad($group->cycle_number, 2, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($group, $institutionId, $totalShares, $surplus, $shareOutNo) {
            $firstEntry = null;

            foreach ($group->vicobaMembers as $member) {
                $amount = (float) $member->share_capital;
                if ($amount <= 0) {
                    continue;
                }

                $entry = VicobaFundLedger::create([
                    'institution_id' => $institutionId, 'group_id' => $group->id,
                    'meeting_id' => null, 'member_id' => $member->id,
                    'client_id' => $member->client_id, 'type' => 'Share_Out',
                    'direction' => 'out', 'amount' => $amount,
                    'note' => $shareOutNo.' share-out to '.($member->client?->full_name ?? 'member'),
                ]);

                $firstEntry ??= $entry;

                DB::table('group_members')->where('id', $member->id)->where('institution_id', $institutionId)->update([
                    'share_capital' => 0,
                ]);
            }

            if ($surplus > 0) {
                $entry = VicobaFundLedger::create([
                    'institution_id' => $institutionId, 'group_id' => $group->id,
                    'member_id' => null, 'client_id' => null, 'type' => 'Share_Out',
                    'direction' => 'out', 'amount' => $surplus,
                    'note' => $shareOutNo.' retained-surplus share-out',
                ]);
                $firstEntry ??= $entry;
            }

            $group->update([
                'cycle_status' => 'ShareOut',
                'last_share_out_at' => today(),
                'loan_fund' => 0,
            ]);

            if ($firstEntry) {
                $journals = app(JournalPoster::class);
                $journals->post($journals->vicobaShareOut($firstEntry, $group, $totalShares, $surplus, Auth::id()));
            }
        });

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'UPDATE', 'entity_type' => 'VicobaShareOut',
            'entity_id' => $group->id, 'entity_code' => $shareOutNo,
            'summary' => 'Closed VICOBA cycle '.$group->cycle_number.' ('.$group->name.') and shared out TZS '.number_format($totalShares + $surplus),
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $group->institution_id,
        ]);

        return redirect()->route('vicoba.show', $group->id)->with('success', 'Cycle '.$group->cycle_number.' closed — share-out '.$shareOutNo.' recorded (TZS '.number_format($totalShares + $surplus).'). Start a new cycle from the group page.');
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
