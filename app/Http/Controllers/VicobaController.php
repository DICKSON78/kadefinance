<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Coa;
use App\Models\Group;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\VicobaFundLedger;
use App\Models\VicobaMeeting;
use App\Models\VicobaMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VicobaController extends Controller
{
    protected function institution()
    {
        return \App\Support\Tenant::institution()
            ?? Auth::user()?->institution;
    }

    public function index()
    {
        $groups = Group::where('is_vicoba', true)->with('members')->orderBy('name')->get();

        $chartLabels = $groups->map(fn ($g) => \Illuminate\Support\Str::limit($g->name, 16))->values();
        $groupFunds = [
            'labels' => $chartLabels,
            'loan' => $groups->map(fn ($g) => round((float) $g->loan_fund))->values(),
            'social' => $groups->map(fn ($g) => round((float) $g->social_fund))->values(),
            'shares' => $groups->map(fn ($g) => round((float) $g->membersShareCapital))->values(),
        ];

        $instId = $groups->first()?->institution_id ?? $this->institution()?->id;
        $since = now()->subMonths(5)->startOfMonth();
        $ledgerRows = VicobaFundLedger::query()
            ->when($instId, fn ($q) => $q->where('institution_id', $instId))
            ->where('created_at', '>=', $since)
            ->get(['created_at', 'direction', 'amount']);
        $months = collect(range(5, 0))->map(fn ($i) => now()->subMonths($i)->format('M y'))->values();
        $yms = collect(range(5, 0))->map(fn ($i) => now()->subMonths($i)->format('Y-m'))->values();
        $fundFlow = [
            'months' => $months,
            'in' => $yms->map(fn ($m) => round((float) $ledgerRows->filter(fn ($r) => $r->created_at?->format('Y-m') === $m && $r->direction === 'in')->sum('amount')))->values(),
            'out' => $yms->map(fn ($m) => round((float) $ledgerRows->filter(fn ($r) => $r->created_at?->format('Y-m') === $m && $r->direction === 'out')->sum('amount')))->values(),
        ];

        return view('vicoba.index', [
            'institution' => $this->institution(),
            'groups' => $groups,
            'totalMembers' => $groups->sum(fn ($g) => $g->members->count()),
            'totalLoanFund' => round($groups->sum('loan_fund')),
            'totalSocialFund' => round($groups->sum('social_fund')),
            'groupFunds' => $groupFunds,
            'fundFlow' => $fundFlow,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'center_id' => ['nullable', 'exists:centers,id'],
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
            'code' => 'VG-' . $seq,
            'description' => $data['description'] ?? 'VICOBA group',
            'institution_id' => \App\Support\Tenant::idForCreate(),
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
            'summary' => 'Created VICOBA group ' . $group->name,
            'new_values' => ['name' => $group->name, 'code' => $group->code],
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => \App\Support\Tenant::idForCreate(),
        ]);

        return redirect()->route('vicoba.show', $group->id)->with('success', 'VICOBA group created (' . $group->code . '). Add members to begin.');
    }

    public function update(Request $request, Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'center_id' => ['nullable', 'exists:centers,id'],
            'share_value' => ['required', 'numeric', 'min:100'],
            'social_fund_amount' => ['required', 'numeric', 'min:0'],
            'fine_amount' => ['nullable', 'numeric', 'min:0'],
            'max_loan_multiple' => ['nullable', 'numeric', 'min:1'],
            'interest_rate' => ['nullable', 'numeric', 'min:0'],
            'cycle_months' => ['nullable', 'integer', 'min:1'],
            'cycle_weeks' => ['nullable', 'integer', 'min:1'],
            'meeting_day' => ['nullable', 'string', 'max:20'],
        ]);

        $group->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? $group->description,
            'branch_id' => $data['branch_id'] ?? null,
            'center_id' => $data['center_id'] ?? null,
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
            'action' => 'UPDATE', 'entity_type' => 'VicobaGroup',
            'entity_id' => $group->id, 'entity_code' => $group->code,
            'summary' => 'Updated VICOBA group ' . $group->name,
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
            'summary' => 'Updated VICOBA member ' . $member->member_no,
            'new_values' => ['role' => $member->role, 'is_active' => (bool) $member->is_active],
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $group->institution_id,
        ]);

        return back()->with('success', 'Member updated.');
    }

    public function show(Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $group->load(['members', 'meetings.items', 'fundLedger', 'loans']);

        return view('vicoba.show', [
            'institution' => $this->institution(),
            'group' => $group,
            'availableClients' => Client::orderBy('first_name')->get(),
        ]);
    }

    public function memberStore(Request $request, Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $request->validate([
            'client_id' => ['required', 'exists:clients,id'],
            'role' => ['nullable', 'string', 'max:40'],
        ]);

        if ($group->members()->where('client_id', $request->input('client_id'))->exists()) {
            throw ValidationException::withMessages(['client_id' => 'This client is already a member of the group.']);
        }

        $seq = str_pad($group->members()->count() + 1, 2, '0', STR_PAD_LEFT);

        $group->members()->attach($request->input('client_id'), [
            'role' => $request->input('role') ?? 'Member',
            'member_no' => 'MB-' . $group->code . '-' . $seq,
            'share_capital' => 0,
            'social_fund' => 0,
            'joined_at' => today(),
            'institution_id' => $group->institution_id,
        ]);

        return back()->with('success', 'Member added to ' . $group->name . '.');
    }

    public function memberDestroy(Request $request, Group $group, VicobaMember $member)
    {
        if ($group->id !== $member->group_id) {
            abort(404);
        }

        if ($member->share_capital > 0 || $member->loanBalance > 0) {
            throw ValidationException::withMessages(['member' => 'Cannot remove a member with share capital or an outstanding loan.']);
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
            'group' => $group->load('members'),
        ]);
    }

    public function meetingStore(Request $request, Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $request->validate([
            'meeting_date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'items' => ['nullable', 'array'],
            'auto_fine_absent' => ['sometimes', 'boolean'],
        ]);

        $items = collect($request->input('items', []));
        $memberRows = [];

        foreach ($group->members()->withPivot('id', 'member_no', 'share_capital', 'social_fund')->get() as $member) {
            $row = $items[$member->pivot->id] ?? [];
            $shares = (int) ($row['shares'] ?? 0);
            $social = (float) ($row['social_fund'] ?? 0);
            $fine = (float) ($row['fine'] ?? 0);
            $repay = (float) ($row['loan_repayment'] ?? 0);
            $disb = (float) ($row['loan_disbursed'] ?? 0);
            $notes = (string) ($row['notes'] ?? '');

            if ($shares < 0 || $social < 0 || $fine < 0 || $repay < 0 || $disb < 0) {
                throw ValidationException::withMessages(['items' => 'Amounts cannot be negative.']);
            }

            $shareValue = $group->config['share_value'];
            $shareAmount = round($shares * $shareValue, 2);

            if ($shares === 0 && $social == 0 && $fine == 0 && $repay == 0 && $disb == 0) {
                continue;
            }

            $memberRows[$member->pivot->id] = [
                'member' => $member,
                'pivotId' => $member->pivot->id,
                'shares' => $shares,
                'shareAmount' => $shareAmount,
                'social' => $social,
                'fine' => $fine,
                'repay' => $repay,
                'disb' => $disb,
                'notes' => $notes,
            ];
        }

        $config = $group->config;
        $maxMultiple = (float) ($config['max_loan_multiple'] ?? 0);
        foreach ($memberRows as $key => $row) {
            if ($row['disb'] <= 0) {
                continue;
            }

            $memberWealth = (float) $row['member']->pivot->share_capital + $row['shareAmount'];
            $maxLoan = $memberWealth * $maxMultiple;
            if ($maxMultiple > 0 && $row['disb'] > $maxLoan) {
                throw ValidationException::withMessages(['items' => sprintf(
                    '%s: disbursement TZS %s exceeds the loan ceiling of %s × shares (TZS %s).',
                    $row['member']->full_name, number_format($row['disb']), number_format($maxMultiple, 1), number_format($maxLoan)
                )]);
            }
        }

        if ($request->boolean('auto_fine_absent') && (float) $config['fine_amount'] > 0) {
            foreach ($group->members()->withPivot('id', 'member_no', 'share_capital', 'social_fund')->get() as $member) {
                if (isset($memberRows[$member->pivot->id])) {
                    continue;
                }

                $memberRows[$member->pivot->id] = [
                    'member' => $member,
                    'pivotId' => $member->pivot->id,
                    'shares' => 0,
                    'shareAmount' => 0,
                    'social' => 0,
                    'fine' => (float) $config['fine_amount'],
                    'repay' => 0,
                    'disb' => 0,
                    'notes' => 'Auto-fine (absent)',
                ];
            }
        }

        $totals = [
            'shares' => round($totalShares = collect($memberRows)->sum('shareAmount'), 2),
            'social' => round(collect($memberRows)->sum('social'), 2),
            'fine' => round(collect($memberRows)->sum('fine'), 2),
            'repay' => round(collect($memberRows)->sum('repay'), 2),
            'disb' => round(collect($memberRows)->sum('disb'), 2),
        ];
        $cashIn = $totals['shares'] + $totals['social'] + $totals['fine'] + $totals['repay'];
        $cashOut = $totals['disb'];

        $available = (float) $group->loan_fund + $totals['repay'];
        if ($cashOut > $available) {
            throw ValidationException::withMessages(['items' => sprintf('Insufficient loan fund. Available: TZS %s; requested disbursements: TZS %s.', number_format($available), number_format($cashOut))]);
        }

        $meetingNo = 'M-' . str_pad($group->meetings()->count() + 1, 3, '0', STR_PAD_LEFT);
        $institutionId = \App\Support\Tenant::idForCreate();

        $saved = DB::transaction(function () use ($group, $request, $meetingNo, $memberRows, $totals, $cashIn, $cashOut, $institutionId, $config) {
            $meeting = VicobaMeeting::create([
                'institution_id' => $institutionId,
                'group_id' => $group->id,
                'meeting_no' => $meetingNo,
                'meeting_date' => $request->input('meeting_date'),
                'status' => 'Open',
                'shares_collected' => $totals['shares'],
                'social_fund_collected' => $totals['social'],
                'fines_collected' => $totals['fine'],
                'loan_repayments_collected' => $totals['repay'],
                'loans_disbursed' => $totals['disb'],
                'cash_in' => $cashIn,
                'cash_out' => $cashOut,
                'notes' => $request->input('notes'),
                'opened_by' => Auth::id(),
            ]);

            foreach ($memberRows as $row) {
                $hasFields = $row['shares'] || $row['social'] || $row['fine'] || $row['repay'] || $row['disb'];
                if (! $hasFields) {
                    continue;
                }

                \App\Models\VicobaMeetingItem::create([
                    'institution_id' => $institutionId,
                    'meeting_id' => $meeting->id,
                    'member_id' => $row['pivotId'],
                    'client_id' => $row['member']->id,
                    'shares' => $row['shares'],
                    'share_amount' => $row['shareAmount'],
                    'social_fund' => $row['social'],
                    'fine' => $row['fine'],
                    'loan_repayment' => $row['repay'],
                    'loan_disbursed' => $row['disb'],
                    'notes' => $row['notes'],
                ]);

                if ($row['shareAmount'] > 0) {
                    VicobaFundLedger::create([
                        'institution_id' => $institutionId, 'group_id' => $group->id,
                        'meeting_id' => $meeting->id, 'member_id' => $row['pivotId'],
                        'client_id' => $row['member']->id, 'type' => 'Share',
                        'direction' => 'in', 'amount' => $row['shareAmount'],
                        'note' => $row['member']->full_name . ' bought ' . $row['shares'] . ' shares',
                    ]);
                }
                if ($row['social'] > 0) {
                    VicobaFundLedger::create([
                        'institution_id' => $institutionId, 'group_id' => $group->id,
                        'meeting_id' => $meeting->id, 'member_id' => $row['pivotId'],
                        'client_id' => $row['member']->id, 'type' => 'Social_Fund',
                        'direction' => 'in', 'amount' => $row['social'],
                        'note' => 'Weekly social fund contribution',
                    ]);
                }
                if ($row['fine'] > 0) {
                    VicobaFundLedger::create([
                        'institution_id' => $institutionId, 'group_id' => $group->id,
                        'meeting_id' => $meeting->id, 'member_id' => $row['pivotId'],
                        'client_id' => $row['member']->id, 'type' => 'Fine',
                        'direction' => 'in', 'amount' => $row['fine'],
                        'note' => 'Meeting fine',
                    ]);
                }
                if ($row['repay'] > 0) {
                    VicobaFundLedger::create([
                        'institution_id' => $institutionId, 'group_id' => $group->id,
                        'meeting_id' => $meeting->id, 'member_id' => $row['pivotId'],
                        'client_id' => $row['member']->id, 'type' => 'Loan_Returned',
                        'direction' => 'in', 'amount' => $row['repay'],
                        'note' => 'Loan repayment installment',
                    ]);
                }
                if ($row['disb'] > 0) {
                    VicobaFundLedger::create([
                        'institution_id' => $institutionId, 'group_id' => $group->id,
                        'meeting_id' => $meeting->id, 'member_id' => $row['pivotId'],
                        'client_id' => $row['member']->id, 'type' => 'Loan_Given',
                        'direction' => 'out', 'amount' => $row['disb'],
                        'note' => 'Internal loan disbursed',
                    ]);

                    $principal = round((float) $row['disb'], 2);
                    $rate = (float) ($config['interest_rate'] ?? 0);
                    $interest = round($principal * $rate / 100, 2);
                    $termWeeks = max(1, (int) ($config['cycle_weeks'] ?? 52));
                    $totalPayable = round($principal + $interest, 2);

                    \App\Models\VicobaLoan::create([
                        'institution_id' => $institutionId,
                        'group_id' => $group->id,
                        'member_id' => $row['pivotId'],
                        'client_id' => $row['member']->id,
                        'loan_no' => 'VL-' . $group->code . '-' . str_pad(\App\Models\VicobaLoan::where('group_id', $group->id)->count() + 1, 3, '0', STR_PAD_LEFT),
                        'principal' => $principal,
                        'interest_rate' => $rate,
                        'interest_amount' => $interest,
                        'total_payable' => $totalPayable,
                        'balance' => $totalPayable,
                        'term_weeks' => $termWeeks,
                        'weekly_installment' => round($totalPayable / $termWeeks, 2),
                        'status' => 'Open',
                        'disbursed_at' => $meeting->meeting_date,
                        'due_at' => $meeting->meeting_date->copy()->addWeeks($termWeeks),
                        'created_by' => Auth::id(),
                    ]);
                }

                if ($row['repay'] > 0) {
                    $remaining = round((float) $row['repay'], 2);
                    $openLoans = \App\Models\VicobaLoan::where('member_id', $row['pivotId'])
                        ->where('status', 'Open')->orderBy('id')->get();
                    foreach ($openLoans as $loan) {
                        if ($remaining <= 0) {
                            break;
                        }

                        $apply = min($remaining, (float) $loan->balance);
                        if ($apply <= 0) {
                            continue;
                        }

                        \App\Models\VicobaLoanRepayment::create([
                            'institution_id' => $institutionId,
                            'group_id' => $group->id,
                            'meeting_id' => $meeting->id,
                            'loan_id' => $loan->id,
                            'member_id' => $row['pivotId'],
                            'client_id' => $row['member']->id,
                            'amount' => $apply,
                            'paid_at' => $meeting->meeting_date,
                            'note' => 'Meeting ' . $meetingNo,
                        ]);

                        $loan->balance = max(0, (float) $loan->balance - $apply);
                        if ((float) $loan->balance <= 0) {
                            $loan->status = 'Closed';
                            $loan->closed_at = now();
                        }
                        $loan->save();

                        $remaining = round($remaining - $apply, 2);
                    }
                }

                $member = DB::table('group_members')->where('id', $row['pivotId'])->where('institution_id', $institutionId)->first();
                DB::table('group_members')->where('id', $row['pivotId'])->where('institution_id', $institutionId)->update([
                    'share_capital' => $member->share_capital + $row['shareAmount'],
                    'social_fund' => $member->social_fund + $row['social'],
                ]);
            }

            $group->increment('loan_fund', $totals['shares'] + $totals['repay'] - $totals['disb']);
            $group->increment('social_fund', $totals['social'] + $totals['fine']);

            $this->postMeetingJournal($group, $totals, $cashIn, $cashOut, $meeting, $request);

            return $meeting;
        });

        return redirect()->route('vicoba.show', $group->id)->with('success', 'Meeting ' . $saved->meeting_no . ' recorded (cash in TZS ' . number_format($cashIn) . ', out TZS ' . number_format($cashOut) . ').');
    }

    protected function postMeetingJournal(Group $group, array $totals, float $cashIn, float $cashOut, VicobaMeeting $meeting, Request $request)
    {
        $cashCoa = Coa::where('code', '1000')->first();
        $shareCoa = Coa::where('code', '3000')->first();
        $socialCoa = Coa::where('code', '2700')->first();
        $portfolioCoa = Coa::where('code', '1500')->first();

        if (! $cashCoa || ! $shareCoa || ! $socialCoa || ! $portfolioCoa || ($cashIn == 0 && $cashOut == 0)) {
            return;
        }

        $je = JournalEntry::create([
            'journal_no' => 'JE-' . date('Y') . '-' . str_pad((JournalEntry::max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT),
            'entry_date' => $meeting->meeting_date,
            'description' => 'VICOBA meeting ' . $meeting->meeting_no . ': ' . $group->name,
            'reference_type' => 'vicoba_meeting',
            'reference_id' => $meeting->id,
            'status' => 'Posted',
            'created_by' => Auth::id(),
            'institution_id' => $group->institution_id,
            'branch_id' => $group->branch_id,
        ]);

        $netCash = $cashIn - $cashOut;
        JournalEntryLine::create([
            'journal_id' => $je->id, 'coa_id' => $cashCoa->id,
            'debit' => max(0, $netCash), 'credit' => max(0, -$netCash),
            'memo' => 'Net cash collected at meeting',
        ]);

        JournalEntryLine::create([
            'journal_id' => $je->id, 'coa_id' => $portfolioCoa->id,
            'debit' => $totals['disb'], 'credit' => $totals['repay'],
            'memo' => 'Internal loans disbursed / repaid',
        ]);

        JournalEntryLine::create([
            'journal_id' => $je->id, 'coa_id' => $shareCoa->id,
            'debit' => 0, 'credit' => $totals['shares'],
            'memo' => 'VICOBA share capital collected',
        ]);

        JournalEntryLine::create([
            'journal_id' => $je->id, 'coa_id' => $socialCoa->id,
            'debit' => 0, 'credit' => $totals['social'] + $totals['fine'],
            'memo' => 'Social fund contributions and fines',
        ]);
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
            'summary' => 'Closed VICOBA meeting ' . $meeting->meeting_no,
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $meeting->institution_id,
        ]);

        return back()->with('success', 'Meeting ' . $meeting->meeting_no . ' closed.');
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
            'certNo' => 'SC-' . $member->group->code . '-' . str_pad($member->id, 3, '0', STR_PAD_LEFT),
        ];

        if ($request->query('view') === 'pdf') {
            $html = view('vicoba.certificate', $data)->render();
            $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => true, 'defaultFont' => 'dejavu sans']);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            return response($dompdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="ShareCertificate_' . $member->member_no . '.pdf"',
            ]);
        }

        return view('vicoba.certificate', $data);
    }

    public function fund(Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $group->load('fundLedger.member.client');

        $rows = $group->fundLedger->sortByDesc('id')->map(fn ($t) => [
            $t->created_at->format('d/m/Y'),
            $t->meeting?->meeting_no ?? '—',
            $t->member?->client?->full_name ?? '—',
            $t->type,
            $t->direction === 'in' ? number_format($t->amount, 2) : '',
            $t->direction === 'out' ? number_format($t->amount, 2) : '',
            $t->note ?? '',
        ])->values()->toArray();

        if (request()->query('view') === 'csv') {
            return $this->csvExport(
                ['Date', 'Meeting', 'Member', 'Type', 'In (TZS)', 'Out (TZS)', 'Note'],
                $rows, 'VICOBA_' . $group->code . '_FundLedger.csv');
        }

        return view('vicoba.fund', ['institution' => $group->institution ?? $this->institution(), 'group' => $group, 'rows' => $rows]);
    }

    public function socialOut(Request $request, Group $group)
    {
        if (! $group->is_vicoba) {
            abort(404);
        }

        $data = $request->validate([
            'member_id' => ['required', 'exists:group_members,id'],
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

        DB::transaction(function () use ($group, $member, $data, $amount, $request) {
            VicobaFundLedger::create([
                'institution_id' => $group->institution_id, 'group_id' => $group->id,
                'meeting_id' => null, 'member_id' => $member->id,
                'client_id' => $member->client_id, 'type' => 'Social_Fund_Out',
                'direction' => 'out', 'amount' => $amount,
                'note' => $data['note'] ?? 'Social fund payout',
            ]);

            $group->decrement('social_fund', $amount);
            $member->decrement('social_fund', $amount);
        });

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'UPDATE', 'entity_type' => 'VicobaFundLedger',
            'entity_id' => $group->id, 'entity_code' => $group->code,
            'summary' => 'Social fund payout of TZS ' . number_format($amount) . ' to ' . ($member->client?->full_name ?? 'member'),
            'new_values' => ['amount' => $amount, 'member' => $member->member_no],
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $group->institution_id,
        ]);

        return back()->with('success', 'Social fund payout recorded (TZS ' . number_format($amount) . ').');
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

        DB::transaction(function () use ($group, $data, $amount, $column, $request) {
            VicobaFundLedger::create([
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
        });

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'UPDATE', 'entity_type' => 'VicobaFundLedger',
            'entity_id' => $group->id, 'entity_code' => $group->code,
            'summary' => 'Fund adjustment ' . $data['direction'] . ' TZS ' . number_format($amount) . ' (' . $column . ')',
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
            $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => true, 'defaultFont' => 'dejavu sans']);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();

            return response($dompdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="VICOBA_' . $group->code . '_CycleReport.pdf"',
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

        $institutionId = \App\Support\Tenant::idForCreate();
        $totalShares = (float) $group->membersShareCapital;
        $surplus = max(0, (float) $group->loan_fund - $totalShares);

        $shareOutNo = 'SO-' . $group->code . '-' . str_pad($group->cycle_number, 2, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($group, $request, $institutionId, $totalShares, $surplus, $shareOutNo) {
            foreach ($group->vicobaMembers as $member) {
                $amount = (float) $member->share_capital;
                if ($amount <= 0) {
                    continue;
                }

                VicobaFundLedger::create([
                    'institution_id' => $institutionId, 'group_id' => $group->id,
                    'meeting_id' => null, 'member_id' => $member->id,
                    'client_id' => $member->client_id, 'type' => 'Share_Out',
                    'direction' => 'out', 'amount' => $amount,
                    'note' => $shareOutNo . ' share-out to ' . ($member->client?->full_name ?? 'member'),
                ]);

                DB::table('group_members')->where('id', $member->id)->where('institution_id', $institutionId)->update([
                    'share_capital' => 0,
                ]);
            }

            if ($surplus > 0) {
                VicobaFundLedger::create([
                    'institution_id' => $institutionId, 'group_id' => $group->id,
                    'member_id' => null, 'client_id' => null, 'type' => 'Share_Out',
                    'direction' => 'out', 'amount' => $surplus,
                    'note' => $shareOutNo . ' retained-surplus share-out',
                ]);
            }

            $group->update([
                'cycle_status' => 'ShareOut',
                'last_share_out_at' => today(),
            ]);

            $this->postShareOutJournal($group, $totalShares, $surplus, $request);
        });

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'UPDATE', 'entity_type' => 'VicobaShareOut',
            'entity_id' => $group->id, 'entity_code' => $shareOutNo,
            'summary' => 'Closed VICOBA cycle ' . $group->cycle_number . ' (' . $group->name . ') and shared out TZS ' . number_format($totalShares + $surplus),
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $group->institution_id,
        ]);

        return redirect()->route('vicoba.show', $group->id)->with('success', 'Cycle ' . $group->cycle_number . ' closed — share-out ' . $shareOutNo . ' recorded (TZS ' . number_format($totalShares + $surplus) . '). Start a new cycle from the group page.');
    }

    protected function postShareOutJournal(Group $group, float $totalShares, float $surplus, Request $request)
    {
        $cashCoa = Coa::where('code', '1000')->first();
        $shareCoa = Coa::where('code', '3000')->first();
        $total = $totalShares + $surplus;

        if (! $cashCoa || ! $shareCoa || $total <= 0) {
            return;
        }

        $je = JournalEntry::create([
            'journal_no' => 'JE-' . date('Y') . '-' . str_pad((JournalEntry::max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT),
            'entry_date' => today(),
            'description' => 'VICOBA share-out ' . $group->code . ' cycle ' . $group->cycle_number . ': ' . $group->name,
            'reference_type' => 'vicoba_shareout',
            'reference_id' => $group->id,
            'status' => 'Posted',
            'created_by' => Auth::id(),
            'institution_id' => $group->institution_id,
            'branch_id' => $group->branch_id,
        ]);

        JournalEntryLine::create([
            'journal_id' => $je->id, 'coa_id' => $shareCoa->id,
            'debit' => $totalShares, 'credit' => 0,
            'memo' => 'Members share capital returned',
        ]);

        if ($surplus > 0) {
            $portfolioCoa = Coa::where('code', '1500')->first();
            if ($portfolioCoa) {
                JournalEntryLine::create([
                    'journal_id' => $je->id, 'coa_id' => $portfolioCoa->id,
                    'debit' => $surplus, 'credit' => 0,
                    'memo' => 'Loan fund surplus shared out',
                ]);
            }
        }

        JournalEntryLine::create([
            'journal_id' => $je->id, 'coa_id' => $cashCoa->id,
            'debit' => 0, 'credit' => $total,
            'memo' => 'Cash paid out at cycle close',
        ]);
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
            'summary' => 'Started VICOBA cycle ' . $group->cycle_number . ' for ' . $group->name,
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $group->institution_id,
        ]);

        return back()->with('success', 'Cycle ' . $group->cycle_number . ' started.');
    }

    protected function csvExport(array $headers, array $rows, string $filename)
    {
        $output = "\xEF\xBB\xBF";
        $output .= implode(',', array_map(fn ($h) => $this->csvCell($h), $headers)) . "\n";
        foreach ($rows as $row) {
            $output .= implode(',', array_map(fn ($c) => $this->csvCell((string) $c), $row)) . "\n";
        }
        return response($output)->withHeaders([
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    protected function csvCell(string $value): string
    {
        $value = str_replace(["\r", "\n"], ' ', $value);
        if (str_contains($value, ',') || str_contains($value, '"')) {
            $value = '"' . str_replace('"', '""', $value) . '"';
        }
        return $value;
    }
}