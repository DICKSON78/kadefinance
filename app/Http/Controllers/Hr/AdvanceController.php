<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PayrollEmployee;
use App\Models\StaffAdvance;
use App\Services\Alerts;
use App\Services\JournalPoster;
use App\Services\StaffRequests;
use App\Support\PayRules;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdvanceController extends Controller
{
    public function __construct(private readonly StaffRequests $requests, private readonly Alerts $alerts, private readonly JournalPoster $journals) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $active = StaffAdvance::where('status', 'Active')->get();

        return view('hr.advances', [
            'rules' => PayRules::settings(Tenant::currentId()),
            'status' => $status,
            'advances' => StaffAdvance::with('employee', 'decider')
                ->when(in_array($status, ['Pending', 'Active', 'Repaid', 'Rejected'], true), fn ($query) => $query->where('status', $status))
                ->latest('id')->listing(),
            'employees' => PayrollEmployee::where('status', 'Active')->orderBy('first_name')->get(),
            'totals' => [
                'waiting' => StaffAdvance::where('status', 'Pending')->count(),
                'active' => $active->count(),
                'lent' => (float) StaffAdvance::whereIn('status', ['Active', 'Repaid'])->sum('amount'),
                'owed' => $active->sum(fn (StaffAdvance $advance) => $advance->balance()),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['employee_id' => ['required', Tenant::exists('payroll_employees')], ...StaffRequests::advanceRules()]);
        $this->requests->advance(PayrollEmployee::findOrFail($data['employee_id']), $data);

        return back()->with('success', 'Advance recorded. It waits for approval.');
    }

    /** Approving an advance pays it out, so the money and the debt enter the books together. */
    public function approve(Request $request, StaffAdvance $advance): RedirectResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
        ]);
        $this->requests->ensureMayDecide($request->user(), $advance->employee);

        DB::transaction(function () use ($request, $advance, $data): void {
            $advance = $this->pending($advance);
            $this->requests->ensureAdvanceAllowed($advance->employee, (float) $advance->amount, $advance->months, $advance->id);
            $advance->update([...$data, 'status' => 'Active', 'decided_by' => $request->user()->id]);
            $this->journals->post($this->journals->staffAdvance($advance));
            AuditLog::record('APPROVE', $advance, $advance->employee->emp_no, 'Salary advance of TZS '.number_format((float) $advance->amount)." paid to {$advance->employee->full_name}");
        });
        $this->alerts->staffRequestDecided($advance->employee, 'a salary advance of TZS '.number_format((float) $advance->amount), true);

        return back()->with('success', 'Advance paid out. Payroll takes it back from '.$advance->first_month.'.');
    }

    public function reject(Request $request, StaffAdvance $advance): RedirectResponse
    {
        $data = $request->validate(['decision_note' => ['required', 'string', 'max:255']]);
        $this->requests->ensureMayDecide($request->user(), $advance->employee);

        DB::transaction(function () use ($request, $advance, $data): void {
            $this->pending($advance)->update([...$data, 'status' => 'Rejected', 'decided_by' => $request->user()->id]);
        });
        $this->alerts->staffRequestDecided($advance->employee, 'a salary advance of TZS '.number_format((float) $advance->amount), false);

        return back()->with('success', 'Advance rejected.');
    }

    /** Money paid back outside the salary, for example by someone who is leaving. */
    public function pay(Request $request, StaffAdvance $advance): RedirectResponse
    {
        DB::transaction(function () use ($request, $advance): void {
            $advance = StaffAdvance::whereKey($advance->id)->lockForUpdate()->firstOrFail();
            abort_unless($advance->status === 'Active', 409, 'This advance is not open.');

            $data = $request->validate([
                'amount' => ['required', 'numeric', 'min:1', 'max:'.$advance->notYetTaken()],
                'paid_on' => ['required', 'date', 'before_or_equal:today'],
                'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'],
            ], ['amount.max' => 'Only TZS '.number_format($advance->notYetTaken()).' is not yet covered by a salary.']);

            $payment = $advance->payments()->create([...$data, 'institution_id' => $advance->institution_id, 'created_by' => $request->user()->id]);
            $this->journals->post($this->journals->staffAdvancePayment($payment));
            $advance->closeWhenRepaid();
            AuditLog::record('PAYMENT', $advance, $advance->employee->emp_no, 'TZS '.number_format((float) $payment->amount)." of a salary advance paid back by {$advance->employee->full_name}");
        });

        return back()->with('success', 'Payment received.');
    }

    private function pending(StaffAdvance $advance): StaffAdvance
    {
        $advance = StaffAdvance::whereKey($advance->id)->lockForUpdate()->firstOrFail();
        abort_unless($advance->status === 'Pending', 409, 'This advance has already been decided.');

        return $advance;
    }
}
