<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PayrollEmployee;
use App\Models\PayrollLeave;
use App\Services\Alerts;
use App\Services\Payroll;
use App\Services\StaffRequests;
use App\Support\LeaveRules;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LeaveController extends Controller
{
    public function __construct(private readonly StaffRequests $requests, private readonly Alerts $alerts) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $today = today()->toDateString();

        return view('hr.leaves', [
            'status' => $status,
            'leaves' => PayrollLeave::with(['employee.leaves', 'approver'])
                ->when(in_array($status, ['Pending', 'Approved', 'Rejected'], true), fn ($query) => $query->where('status', $status))
                ->latest('leave_from')->latest('id')->listing(),
            'employees' => PayrollEmployee::where('status', 'Active')->with('leaves')->orderBy('first_name')->get(),
            'counts' => PayrollLeave::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'away' => PayrollLeave::where('status', 'Approved')->whereDate('leave_from', '<=', $today)->whereDate('leave_to', '>=', $today)->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['employee_id' => ['required', Tenant::exists('payroll_employees')], ...StaffRequests::leaveRules(), 'is_granted' => ['nullable', 'boolean']]);
        $leave = $this->requests->leave(PayrollEmployee::with('leaves')->findOrFail($data['employee_id']), $data);

        return back()->with('success', "Leave of {$leave->total_days} days recorded. It waits for approval.");
    }

    public function approve(Request $request, PayrollLeave $leave): RedirectResponse
    {
        return $this->decide($request, $leave, true);
    }

    public function reject(Request $request, PayrollLeave $leave): RedirectResponse
    {
        return $this->decide($request, $leave, false);
    }

    private function decide(Request $request, PayrollLeave $leave, bool $approve): RedirectResponse
    {
        if ($leave->status !== 'Pending') {
            return back()->withErrors(['general' => 'This leave has already been decided.']);
        }

        $employee = $leave->employee;
        $this->requests->ensureMayDecide($request->user(), $employee);

        if ($approve && isset(LeaveRules::TYPES[$leave->leave_type])) {
            $this->requests->ensureLeaveAllowed($employee, $leave);
        }

        $leave->update(['status' => $approve ? 'Approved' : 'Rejected', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
        AuditLog::record($approve ? 'APPROVE' : 'REJECT', $leave, $employee->emp_no, "{$leave->leave_type} leave of {$leave->total_days} days for {$employee->full_name}");
        $this->alerts->staffRequestDecided($employee, "{$leave->total_days} days of ".strtolower($leave->leave_type).' leave', $approve);

        // Full pay stays full pay; only leave that costs something is too late for a month already approved.
        $late = $approve && ($leave->leave_type === 'Sick' || ! (LeaveRules::TYPES[$leave->leave_type]['paid'] ?? true)) ? app(Payroll::class)->closedMonths($employee->id, $leave->leave_from, $leave->leave_to) : [];

        return back()->with('success', 'Leave '.($approve ? 'approved' : 'rejected')." for {$employee->full_name}.".($late ? ' The salary of '.implode(', ', $late).' is already approved and does not change. Take its approval back, or take the days from the next salary.' : ''));
    }
}
