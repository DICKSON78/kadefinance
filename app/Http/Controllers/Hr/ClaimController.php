<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\Document;
use App\Models\PayrollEmployee;
use App\Models\StaffClaim;
use App\Services\Alerts;
use App\Services\Costs;
use App\Services\StaffRequests;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Money employees spent for the office. Paying it back makes an expense in the books. */
class ClaimController extends Controller
{
    public function __construct(private readonly StaffRequests $requests, private readonly Alerts $alerts) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $all = StaffClaim::with('expense')->get(['id', 'status', 'amount', 'expense_id', 'decided_at']);
        $paid = $all->filter(fn (StaffClaim $claim) => $claim->standing() === 'Paid');

        return view('hr.claims', [
            'status' => $status,
            'claims' => StaffClaim::with('employee', 'decider', 'documents', 'expense')->when(in_array($status, ['Pending', 'Paid', 'Rejected'], true), fn ($query) => $query->where('status', $status))->latest('id')->listing(),
            'employees' => PayrollEmployee::where('status', 'Active')->orderBy('first_name')->get(),
            'accounts' => Coa::where('type', 'Expense')->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'totals' => [
                'waiting' => $all->where('status', 'Pending')->count(), 'owed' => $all->where('status', 'Pending')->sum('amount'),
                'year' => $paid->filter(fn (StaffClaim $claim) => $claim->decided_at?->isCurrentYear())->sum('amount'), 'rejected' => $all->where('status', 'Rejected')->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $employee = PayrollEmployee::findOrFail($request->validate(['employee_id' => ['required', Tenant::exists('payroll_employees')]])['employee_id']);
        self::write($request, $employee);

        return back()->with('success', 'Saved. It waits to be paid.');
    }

    public static function write(Request $request, PayrollEmployee $employee): StaffClaim
    {
        $data = $request->validate([
            'spent_on' => ['required', 'date', 'before_or_equal:today'], 'description' => ['required', 'string', 'max:255'], 'amount' => ['required', 'numeric', 'min:1'],
            'file' => ['nullable', ...Document::fileRules()],
        ]);

        return DB::transaction(function () use ($request, $employee, $data): StaffClaim {
            $claim = $employee->claims()->create([...array_diff_key($data, ['file' => 1]), 'institution_id' => $employee->institution_id, 'status' => 'Pending', 'created_by' => $request->user()->id]);
            if ($request->hasFile('file')) {
                Document::attach($claim, $request->file('file'), 'Fiscal receipt (EFD)');
            }
            AuditLog::record('CREATE', $claim, $employee->emp_no, 'TZS '.number_format($claim->amount)." spent by {$employee->full_name}: {$claim->description}");

            return $claim;
        });
    }

    public function pay(Request $request, StaffClaim $claim, Costs $costs): RedirectResponse
    {
        $data = $request->validate([
            'coa_id' => ['required', Tenant::exists('coas')], 'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'], 'reference_no' => ['nullable', 'string', 'max:100'],
        ]);
        $this->requests->ensureMayDecide($request->user(), $claim->employee);

        DB::transaction(function () use ($request, $claim, $costs, $data): void {
            $claim = $this->pending($claim);
            $expense = $costs->expense($claim->institution_id, [
                'coa_id' => $data['coa_id'], 'amount' => $claim->amount, 'description' => $claim->description, 'payee' => $claim->employee->full_name, 'expense_date' => $data['paid_on'],
                'payment_method' => $data['payment_method'], 'reference_no' => $data['reference_no'] ?? null, 'branch_id' => $claim->employee->branch_id,
            ], $request->user()->id);
            $claim->update(['status' => 'Paid', 'expense_id' => $expense->id, 'decided_by' => $request->user()->id, 'decided_at' => now()]);
            AuditLog::record('PAY', $claim, $claim->employee->emp_no, 'TZS '.number_format($claim->amount)." paid back to {$claim->employee->full_name}");
        });
        $this->alerts->staffRequestDecided($claim->employee, 'TZS '.number_format($claim->amount).' you spent', true);

        return back()->with('success', "Paid back to {$claim->employee->full_name} and written in the books.");
    }

    public function reject(Request $request, StaffClaim $claim): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->requests->ensureMayDecide($request->user(), $claim->employee);
        DB::transaction(fn () => $this->pending($claim)->update(['status' => 'Rejected', 'decision_note' => $data['reason'], 'decided_by' => $request->user()->id, 'decided_at' => now()]));
        AuditLog::record('REJECT', $claim, $claim->employee->emp_no, 'TZS '.number_format($claim->amount)." of {$claim->employee->full_name} is not paid back: {$data['reason']}");
        $this->alerts->staffRequestDecided($claim->employee, 'TZS '.number_format($claim->amount).' you spent', false);

        return back()->with('success', 'Claim rejected.');
    }

    private function pending(StaffClaim $claim): StaffClaim
    {
        $claim = StaffClaim::whereKey($claim->id)->lockForUpdate()->firstOrFail();
        abort_unless($claim->status === 'Pending', 409, 'This claim has already been decided.');

        return $claim;
    }
}
