<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PayrollController;
use App\Models\PayrollEmployee;
use App\Models\PayrollSalary;
use App\Services\StaffRequests;
use App\Support\LeaveRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** What an employee sees and asks for without going through the office. */
class MyWorkController extends Controller
{
    public function show(Request $request): View
    {
        $employee = $this->employee($request);
        $employee?->load(['leaves', 'documents', 'branch', 'advances' => fn ($query) => $query->latest('id')]);

        return view('hr.me', [
            'employee' => $employee,
            'balances' => $employee ? LeaveRules::balances($employee) : [],
            'today' => $employee?->attendances()->whereDate('day', today())->first(),
            'salaries' => $employee?->salaries()->whereIn('status', ['Approved', 'Paid'])->latest('payroll_month')->take(12)->get() ?? collect(),
        ]);
    }

    /** First click of the day is the arrival, the second the departure. */
    public function clock(Request $request): RedirectResponse
    {
        $employee = $this->employee($request) ?? abort(404);
        $entry = $employee->attendances()->whereDate('day', today())->first();

        if (! $entry) {
            $employee->attendances()->create([
                'institution_id' => $employee->institution_id, 'day' => today()->toDateString(), 'status' => 'Present',
                'time_in' => now()->format('H:i'), 'created_by' => $request->user()->id,
            ]);

            return back()->with('success', 'Good day! You arrived at '.now()->format('H:i').'.');
        }

        abort_if($entry->status === 'Absent' || $entry->time_out !== null, 409, 'Your day is already closed. Ask the office to correct it.');
        $entry->update(['time_out' => now()->format('H:i')]);

        return back()->with('success', 'You left at '.now()->format('H:i').'.');
    }

    public function leave(Request $request, StaffRequests $requests): RedirectResponse
    {
        $employee = $this->employee($request) ?? abort(404);
        $requests->leave($employee->load('leaves'), $request->validate(StaffRequests::leaveRules()));

        return back()->with('success', 'Leave requested. You will be told when it is decided.');
    }

    public function advance(Request $request, StaffRequests $requests): RedirectResponse
    {
        $employee = $this->employee($request) ?? abort(404);
        $requests->advance($employee, $request->validate(StaffRequests::advanceRules()));

        return back()->with('success', 'Advance requested. You will be told when it is decided.');
    }

    public function payslip(Request $request, PayrollSalary $salary): View|Response
    {
        abort_unless($salary->employee_id === $this->employee($request)?->id && in_array($salary->status, ['Approved', 'Paid'], true), 404);

        $salary->load(['employee', 'breakdowns.payhead', 'run']);

        return $request->query('view') === 'pdf' ? PayrollController::payslipPdf($salary) : view('payroll.payslip', ['salary' => $salary, 'backUrl' => route('hr.me')]);
    }

    private function employee(Request $request): ?PayrollEmployee
    {
        return PayrollEmployee::where('user_id', $request->user()->id)->first();
    }
}
