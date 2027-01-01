<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PayrollController;
use App\Models\PayrollEmployee;
use App\Models\PayrollSalary;
use App\Models\StaffAppraisal;
use App\Services\Alerts;
use App\Services\Payslips;
use App\Services\StaffRequests;
use App\Services\StatutoryReturns;
use App\Support\LeaveRules;
use App\Support\PayRules;
use App\Support\Tenant;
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
        $employee?->load(['leaves', 'documents', 'branch', 'pays', 'claims.expense', 'claims.documents', 'appraisals' => fn ($query) => $query->latest('ends_on'), 'advances' => fn ($query) => $query->latest('id')]);

        return view('hr.me', [
            'rules' => PayRules::settings(Tenant::currentId()),
            'employee' => $employee,
            'balances' => $employee ? LeaveRules::balances($employee) : [],
            'today' => $employee?->attendances()->whereDate('day', today())->first(),
            'reviews' => StaffAppraisal::with('employee')->where('reviewer_id', $request->user()->id)->whereNull('reviewed_at')->get(),
            'years' => $employee?->salaries()->whereIn('status', ['Approved', 'Paid'])->pluck('payroll_month')->map(fn (string $month) => substr($month, 0, 4))->unique()->sortDesc()->values() ?? collect(),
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

        $salary->slip_seen_at ?? $salary->update(['slip_seen_at' => now()]);

        return $request->query('view') === 'pdf' ? PayrollController::payslipPdf($salary, $request->string('lang')->toString()) : view('payroll.payslip', [...Payslips::data($salary, $request->string('lang')->toString()), 'backUrl' => route('hr.me')]);
    }

    public function year(Request $request, int $year, StatutoryReturns $returns): Response
    {
        return PayrollController::yearPdf($this->employee($request) ?? abort(404), $year, $returns);
    }

    /** Money spent for the office, with its receipt. */
    public function claim(Request $request, Alerts $alerts): RedirectResponse
    {
        $employee = $this->employee($request) ?? abort(404);
        $claim = ClaimController::write($request, $employee);
        $alerts->staffRequest($employee, 'TZS '.number_format($claim->amount).' spent for the office', 'hr.claims');

        return back()->with('success', 'Sent. You will be told when it is paid.');
    }

    /** The employee marks the own work first, and answers the review at the end. */
    public function appraisal(Request $request, StaffAppraisal $appraisal, Alerts $alerts): RedirectResponse
    {
        abort_unless($appraisal->employee_id === $this->employee($request)?->id, 404);
        if ($appraisal->reviewed_at === null) {
            $data = $request->validate(['marks' => ['required', 'array'], 'marks.*' => ['required', 'integer', 'between:1,5'], 'note' => ['nullable', 'string', 'max:2000']]);
            $appraisal->update(['goals' => array_map(fn (array $goal, int $at) => [...$goal, 'self' => (int) ($data['marks'][$at] ?? abort(422, 'Give every goal a mark.'))], $appraisal->goals, array_keys($appraisal->goals)), 'self_note' => $data['note'] ?? null, 'self_at' => now()]);
            $alerts->appraisalReady($appraisal);

            return back()->with('success', 'Sent to your reviewer.');
        }
        abort_if($appraisal->seen_at !== null, 409, 'This review is finished.');
        $appraisal->update(['answer' => $request->validate(['note' => ['nullable', 'string', 'max:2000']])['note'] ?? null, 'seen_at' => now()]);

        return back()->with('success', 'Saved that you have seen the review.');
    }

    private function employee(Request $request): ?PayrollEmployee
    {
        return PayrollEmployee::where('user_id', $request->user()->id)->first();
    }
}
