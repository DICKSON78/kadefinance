<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeePayhead;
use App\Models\PayrollLeave;
use App\Models\PayrollPayhead;
use App\Models\StaffAdvance;
use App\Models\StaffAttendance;
use App\Models\StaffRecord;
use App\Models\User;
use App\Support\LeaveRules;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffController extends Controller
{
    /** Contracts and probations ending within this many days ask for attention. */
    private const NOTICE_DAYS = 60;

    public function overview(): View
    {
        $today = today()->toDateString();
        $staff = PayrollEmployee::where('status', 'Active')->with('branch')->orderBy('first_name')->get();
        $entries = StaffAttendance::whereDate('day', $today)->get();
        $soon = today()->addDays(self::NOTICE_DAYS);

        return view('hr.index', [
            'staff' => $staff,
            'present' => $entries->whereIn('status', ['Present', 'Late'])->count(),
            'absent' => $entries->where('status', 'Absent')->count(),
            'away' => PayrollLeave::with('employee')->where('status', 'Approved')->whereDate('leave_from', '<=', $today)->whereDate('leave_to', '>=', $today)->get(),
            'leaveRequests' => PayrollLeave::with('employee')->where('status', 'Pending')->oldest('leave_from')->get(),
            'advanceRequests' => StaffAdvance::with('employee')->where('status', 'Pending')->oldest('id')->get(),
            'ending' => $staff->flatMap(fn (PayrollEmployee $employee) => collect(['Contract' => $employee->contract_ends_on, 'Probation' => $employee->probation_ends_on])
                ->filter(fn ($date, string $what) => $date && $date <= $soon && ($what === 'Contract' || $date >= today()))
                ->map(fn ($date, string $what) => ['employee' => $employee, 'what' => $what, 'date' => $date])->values())->sortBy('date')->values(),
            'departments' => $staff->countBy(fn (PayrollEmployee $employee) => $employee->department ?: 'No department')->sortDesc(),
            'types' => $staff->countBy(fn (PayrollEmployee $employee) => $employee->employment_type ?: 'Not set')->sortDesc(),
        ]);
    }

    public function index(Request $request): View
    {
        $search = $request->query('search');
        $department = $request->query('department');
        $status = $request->query('status', 'Active');

        return view('hr.staff.index', [
            'employees' => PayrollEmployee::with('branch')
                ->when($status !== 'all', fn ($query) => $query->where('status', $status))
                ->when($department, fn ($query) => $query->where('department', $department))
                ->when($search, fn ($query) => $query->where(fn ($match) => $match->whereAny(['first_name', 'last_name', 'emp_no', 'phone', 'designation'], 'like', "%{$search}%")))
                ->orderBy('first_name')->paginate(25)->withQueryString(),
            'departments' => $this->departments(),
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        return $this->form(new PayrollEmployee(['status' => 'Active', 'weekly_hours' => 45, 'nationality' => 'Tanzanian']));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $employee = DB::transaction(function () use ($request, $data): PayrollEmployee {
            $employee = PayrollEmployee::create([
                ...$data,
                'emp_no' => $data['emp_no'] ?? $this->nextNumber(),
                'basic_salary' => $data['basic_salary'] ?? 0,
                'status' => 'Active',
                'institution_id' => Tenant::currentId(),
                'created_by' => $request->user()->id,
            ]);

            // Tax and social security apply to every employee from the first salary.
            PayrollPayhead::where('category', 'like', 'stat-%')->where('status', 'Active')->get()
                ->each(fn (PayrollPayhead $payhead) => PayrollEmployeePayhead::create([
                    'employee_id' => $employee->id, 'payhead_id' => $payhead->id, 'amount' => 0,
                    'effective_from' => $employee->joining_date ?? today(), 'is_active' => true, 'created_by' => $request->user()->id,
                ]));
            AuditLog::record('CREATE', $employee, $employee->emp_no, 'Added employee '.$employee->full_name);

            return $employee;
        });

        return redirect()->route('hr.staff.show', $employee)->with('success', "{$employee->full_name} added.");
    }

    public function show(PayrollEmployee $employee): View
    {
        $employee->load([
            'branch', 'user', 'leaves' => fn ($query) => $query->latest('leave_from'), 'documents.author', 'assets',
            'records' => fn ($query) => $query->with('author')->latest('happened_on'), 'advances' => fn ($query) => $query->latest('id'),
        ]);

        return view('hr.staff.show', [
            'employee' => $employee,
            'balances' => LeaveRules::balances($employee),
            'payheads' => $employee->payheads()->with('payhead')->where('is_active', true)->get(),
            'salaries' => $employee->salaries()->latest('payroll_month')->take(12)->get(),
            'attendance' => $employee->attendances()->latest('day')->take(31)->get(),
        ]);
    }

    public function edit(PayrollEmployee $employee): View
    {
        return $this->form($employee);
    }

    public function update(Request $request, PayrollEmployee $employee): RedirectResponse
    {
        $data = $this->validated($request, $employee);
        $salary = (float) $employee->basic_salary;
        $employee->update([...$data, 'emp_no' => $data['emp_no'] ?? $employee->emp_no, 'basic_salary' => $data['basic_salary'] ?? 0]);

        AuditLog::record('UPDATE', $employee, $employee->emp_no, 'Updated employee '.$employee->full_name
            .($salary !== (float) $employee->basic_salary ? ', basic salary from TZS '.number_format($salary).' to TZS '.number_format((float) $employee->basic_salary) : ''));

        return redirect()->route('hr.staff.show', $employee)->with('success', "{$employee->full_name} updated.");
    }

    public function toggle(PayrollEmployee $employee): RedirectResponse
    {
        $employee->update(['status' => $employee->status === 'Active' ? 'Inactive' : 'Active']);
        AuditLog::record('UPDATE', $employee, $employee->emp_no, "{$employee->full_name} is now ".strtolower($employee->status));

        return back()->with('success', "{$employee->full_name} is now ".strtolower($employee->status).'.');
    }

    /** The written particulars every employee must be given (section 15 of the Act). */
    public function particulars(PayrollEmployee $employee): View
    {
        return view('hr.staff.particulars', ['employee' => $employee->load('branch'), 'allowances' => $employee->activePayheads()->with('payhead')->get()
            ->filter(fn ($item) => $item->payhead?->type === 'Earning' && $item->payhead->code !== 'BASIC')]);
    }

    public function record(Request $request, PayrollEmployee $employee): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(StaffRecord::TYPES)],
            'happened_on' => ['required', 'date', 'before_or_equal:today'],
            'title' => ['required', 'string', 'max:255'],
            'details' => ['nullable', 'string', 'max:5000'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
        ]);
        $employee->records()->create([...$data, 'institution_id' => $employee->institution_id, 'created_by' => $request->user()->id]);
        AuditLog::record('STAFF_RECORD', $employee, $employee->emp_no, "{$data['type']} for {$employee->full_name}: {$data['title']}");

        return redirect()->to(route('hr.staff.show', $employee).'#records')->with('success', 'Record saved.');
    }

    private function form(PayrollEmployee $employee): View
    {
        return view('hr.staff.form', [
            'employee' => $employee,
            'users' => User::when(Tenant::currentId(), fn ($query, $id) => $query->where('institution_id', $id))->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'departments' => $this->departments(),
        ]);
    }

    /** @return list<string> */
    private function departments(): array
    {
        return PayrollEmployee::whereNotNull('department')->where('department', '!=', '')->distinct()->orderBy('department')->pluck('department')->all();
    }

    private function nextNumber(): string
    {
        $number = PayrollEmployee::count();

        do {
            $code = 'EMP-'.str_pad((string) ++$number, 3, '0', STR_PAD_LEFT);
        } while (PayrollEmployee::where('emp_no', $code)->exists());

        return $code;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?PayrollEmployee $employee = null): array
    {
        $unique = fn (string $column) => Rule::unique('payroll_employees', $column)->where('institution_id', $employee?->institution_id ?? Tenant::currentId())->ignore($employee);

        return $request->validate([
            'emp_no' => ['nullable', 'string', 'max:60', $unique('emp_no')],
            'user_id' => ['nullable', Tenant::exists('users'), $unique('user_id')],
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'gender' => ['nullable', 'in:Male,Female'],
            'dob' => ['nullable', 'date', 'before:today'],
            'marital_status' => ['nullable', 'in:Single,Married,Divorced,Widowed,Separated'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'id_type' => ['nullable', 'string', 'max:60'],
            'id_number' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'emergency_name' => ['nullable', 'string', 'max:255'],
            'emergency_relationship' => ['nullable', 'string', 'max:80'],
            'emergency_phone' => ['nullable', 'string', 'max:60'],
            'designation' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'employment_type' => ['nullable', 'string', 'max:40'],
            'joining_date' => ['nullable', 'date'],
            'probation_ends_on' => ['nullable', 'date', 'after_or_equal:joining_date'],
            'contract_ends_on' => ['nullable', 'date', 'after_or_equal:joining_date'],
            'place_of_recruitment' => ['nullable', 'string', 'max:255'],
            'weekly_hours' => ['nullable', 'numeric', 'min:1', 'max:45'],
            'job_description' => ['nullable', 'string', 'max:5000'],
            'exit_date' => ['nullable', 'date', 'after_or_equal:joining_date'],
            'exit_reason' => ['nullable', 'string', 'max:255'],
            'basic_salary' => ['nullable', 'numeric', 'min:0'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_branch' => ['nullable', 'string', 'max:120'],
            'bank_account_no' => ['nullable', 'string', 'max:60'],
            'nssf_no' => ['nullable', 'string', 'max:60'],
            'tin' => ['nullable', 'string', 'max:60'],
        ], ['user_id.unique' => 'This login already belongs to another employee.']);
    }
}
