<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\JobApplicant;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeePayhead;
use App\Models\PayrollExtra;
use App\Models\PayrollLeave;
use App\Models\StaffAdvance;
use App\Models\StaffAttendance;
use App\Models\StaffClaim;
use App\Models\StaffRecord;
use App\Models\User;
use App\Services\ListCards;
use App\Services\Payroll;
use App\Services\PdfPaper;
use App\Services\StaffExit;
use App\Support\LeaveRules;
use App\Support\MoneyPlaces;
use App\Support\PayRules;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffController extends Controller
{
    /** Contracts and probations ending within this many days ask for attention. */
    private const NOTICE_DAYS = 60;

    /** Written when the employee is added, and changed only through PayController after that. */
    private const PAY_FIELDS = ['basic_salary', 'pay_method', 'bank_name', 'bank_branch', 'bank_account_no', 'phone_network', 'phone_money_no'];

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
            'claimRequests' => StaffClaim::with('employee')->where('status', 'Pending')->oldest('id')->get(),
            'travel' => $this->travelDue($staff),
            'ending' => $staff->flatMap(fn (PayrollEmployee $employee) => collect(['Contract' => $employee->contract_ends_on, 'Probation' => $employee->probation_ends_on])
                ->filter(fn ($date, string $what) => $date && $date <= $soon && ($what === 'Contract' || $date >= today()))
                ->map(fn ($date, string $what) => ['employee' => $employee, 'what' => $what, 'date' => $date])->values())->sortBy('date')->values(),
            'departments' => $staff->countBy(fn (PayrollEmployee $employee) => $employee->department ?: 'No department')->sortDesc(),
            'types' => $staff->countBy(fn (PayrollEmployee $employee) => $employee->employment_type ?: 'Not set')->sortDesc(),
        ]);
    }

    /**
     * Leave travel allowance is owed once in every two years of service (GN 605A of 2025, para. 5(2)).
     *
     * @param  EloquentCollection<int, PayrollEmployee>  $staff
     * @return Collection<int, array{employee: PayrollEmployee, last: ?string}>
     */
    private function travelDue(EloquentCollection $staff): Collection
    {
        $last = PayrollExtra::whereIn('employee_id', $staff->modelKeys())->where('kind', 'Leave travel allowance')->selectRaw('employee_id, max(payroll_month) as month')->groupBy('employee_id')->pluck('month', 'employee_id');
        $since = today()->subMonthsNoOverflow(PayRules::TRAVEL_MONTHS);

        return $staff->filter(fn (PayrollEmployee $one) => $one->joining_date?->lte($since) && ($last[$one->id] ?? '') <= $since->format('Y-m'))
            ->map(fn (PayrollEmployee $one) => ['employee' => $one, 'last' => $last[$one->id] ?? null])->values()->toBase();
    }

    public function index(Request $request): View
    {
        $search = $request->query('search');
        $department = $request->query('department');
        $status = $request->query('status', 'Active');

        return view('hr.staff.index', ['cards' => app(ListCards::class)->staff(),
            'employees' => PayrollEmployee::with('branch')
                ->when($status !== 'all', fn ($query) => $query->where('status', $status))
                ->when($department, fn ($query) => $query->where('department', $department))
                ->searched($search)
                ->orderBy('first_name')->listing(search: false),
            'departments' => $this->departments(),
            'status' => $status,
        ]);
    }

    public function create(Request $request): View
    {
        $hired = $request->query('applicant') ? JobApplicant::with('opening')->whereNull('employee_id')->findOrFail($request->query('applicant')) : null;

        return $this->form(new PayrollEmployee(['status' => 'Active', 'weekly_hours' => 45, 'nationality' => 'Tanzanian', 'is_resident' => true, 'pay_method' => 'Bank', ...($hired ? [
            'first_name' => $hired->first_name, 'last_name' => $hired->last_name, 'gender' => $hired->gender, 'phone' => $hired->phone, 'email' => $hired->email,
            'designation' => $hired->opening->title, 'department' => $hired->opening->department, 'branch_id' => $hired->opening->branch_id,
        ] : [])]), $hired);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $employee = DB::transaction(function () use ($request, $data): PayrollEmployee {
            $employee = PayrollEmployee::create([
                ...$data,
                'emp_no' => $data['emp_no'] ?? PayrollEmployee::nextNumber(),
                'basic_salary' => $data['basic_salary'] ?? 0,
                'status' => 'Active',
                'institution_id' => Tenant::currentId(),
                'created_by' => $request->user()->id,
            ]);

            $employee->addStatutoryPayheads($request->user()->id);
            AuditLog::record('CREATE', $employee, $employee->emp_no, 'Added employee '.$employee->full_name);
            if ($hired = JobApplicant::whereNull('employee_id')->find($request->input('applicant'))) {
                $hired->update(['stage' => 'Hired', 'employee_id' => $employee->id]);
                $hired->documents()->update(['documentable_type' => $employee->getMorphClass(), 'documentable_id' => $employee->id]);
            }

            return $employee;
        });

        return redirect()->route('hr.staff.show', $employee)->with('success', "{$employee->full_name} added.");
    }

    public function show(PayrollEmployee $employee): View
    {
        $employee->load([
            'branch', 'user', 'leaves' => fn ($query) => $query->latest('leave_from'), 'documents.author', 'assets',
            'records' => fn ($query) => $query->with('author')->latest('happened_on'), 'advances' => fn ($query) => $query->latest('id'),
            'pays' => fn ($query) => $query->with('author')->latest('effective_from'), 'benefits' => fn ($query) => $query->latest('first_month'), 'appraisals' => fn ($query) => $query->latest('ends_on'), 'claims.expense',
        ]);
        $month = today()->format('Y-m');

        return view('hr.staff.show', [
            'employee' => $employee,
            'balances' => LeaveRules::balances($employee),
            'payheads' => PayrollEmployeePayhead::inForce($employee, today(), today()),
            'least' => PayRules::minimumFor($employee, $month),
            'loanRate' => PayRules::settings($employee->institution_id)['loan_rate'],
            'years' => $employee->salaries()->whereIn('status', ['Approved', 'Paid'])->pluck('payroll_month')->map(fn (string $one) => substr($one, 0, 4))->unique()->sortDesc()->values(),
            'missing' => $this->missing($employee),
            'loans' => $employee->staffLoans()->with('loan')->latest('id')->get(),
            'salaries' => $employee->salaries()->latest('payroll_month')->take(12)->get(),
            'attendance' => $employee->attendances()->latest('day')->take(31)->get(),
        ]);
    }

    /** @return list<string> What a complete staff file has and this one does not. */
    private function missing(PayrollEmployee $employee): array
    {
        $papers = $employee->documents->pluck('type');

        return array_keys(array_filter([
            'Signed contract' => ! $papers->contains('Contract'), 'Identity card' => ! $papers->contains('Identity card'), 'ID number' => blank($employee->id_number), 'NSSF number' => blank($employee->nssf_no), 'TIN' => blank($employee->tin),
            'Where the salary is paid' => ! $employee->canBePaidBy((string) $employee->pay_method), 'Start date' => $employee->joining_date === null, 'Emergency contact' => blank($employee->emergency_phone), 'Phone' => blank($employee->phone),
            'Contract end date' => $employee->employment_type === 'Fixed term' && $employee->contract_ends_on === null,
        ]));
    }

    public function edit(PayrollEmployee $employee): View
    {
        return $this->form($employee);
    }

    public function update(Request $request, PayrollEmployee $employee): RedirectResponse
    {
        $data = $this->validated($request, $employee);
        // Pay and where it goes are changed on their own, with a second person.
        $data = array_diff_key($data, array_flip(self::PAY_FIELDS));
        $employee->update([...$data, 'emp_no' => $data['emp_no'] ?? $employee->emp_no]);

        $changes = AuditLog::changes($employee);
        app(Payroll::class)->refreshDrafts(null, $employee->id);

        AuditLog::record('UPDATE', $employee, $employee->emp_no, 'Updated employee '.$employee->full_name.$changes);

        return redirect()->route('hr.staff.show', $employee)->with('success', "{$employee->full_name} updated.");
    }

    /** Final dues worked out from the choices in the address, for the office to check and correct. */
    public function leaving(Request $request, PayrollEmployee $employee, StaffExit $exit): View|RedirectResponse
    {
        if (! $employee->joining_date) {
            return redirect()->route('hr.staff.edit', $employee)->with('error', 'Fill in the day the employee started; final dues depend on it.');
        }
        $data = [...['last_day' => ($employee->exit_date ?? today())->toDateString(), 'kind' => $employee->exit_kind ?? 'Resigned', 'notice' => 'worked', 'days' => 5], ...$request->validate(self::leavingRules($employee, 'sometimes'))];

        return view('hr.staff.leaving', [
            'employee' => $employee, 'chosen' => $data, 'dues' => $exit->propose($employee, CarbonImmutable::parse($data['last_day']), $data['kind'], $data['notice'], (int) $data['days']),
            'advances' => $employee->advances()->where('status', 'Active')->get()->sum(fn (StaffAdvance $advance) => $advance->balance()),
            'assets' => $employee->assets()->get(),
        ]);
    }

    public function leave(Request $request, PayrollEmployee $employee, StaffExit $exit): RedirectResponse
    {
        abort_unless($employee->joining_date !== null, 422);
        $data = $request->validate([
            ...self::leavingRules($employee, 'required'), 'reason' => ['nullable', 'string', 'max:255'],
            'amounts' => ['array'], ...collect(PayrollExtra::LEAVING)->mapWithKeys(fn ($rule, string $kind) => ["amounts.{$kind}" => ['nullable', 'numeric', 'min:0']])->all(),
        ]);
        $exit->record($employee, CarbonImmutable::parse($data['last_day']), $data['kind'], $data['reason'] ?? null, array_map('floatval', $data['amounts'] ?? []));
        AuditLog::record('UPDATE', $employee, $employee->emp_no, "{$employee->full_name} leaves after {$data['last_day']}: {$data['kind']}");

        return redirect()->route('hr.staff.show', $employee)->with('success', 'Saved. The final dues are paid with the salary of '.substr($data['last_day'], 0, 7).'.');
    }

    public function comeBack(PayrollEmployee $employee, StaffExit $exit): RedirectResponse
    {
        $exit->undo($employee);
        AuditLog::record('UPDATE', $employee, $employee->emp_no, "{$employee->full_name} is back at work");

        return back()->with('success', "{$employee->full_name} is back at work.");
    }

    /** Every employee who leaves is given one (section 44 of the Act). */
    public function certificate(Request $request, PayrollEmployee $employee): View|Response
    {
        abort_unless($employee->exit_date !== null, 404);
        $employee->load('branch');
        $rows = array_map(e(...), array_filter(['Name' => $employee->full_name, 'Employee number' => $employee->emp_no, 'Position' => $employee->designation, 'Department' => $employee->department, 'Place of work' => $employee->branch?->name,
            'Started' => $employee->joining_date?->format('d F Y'), 'Last working day' => $employee->exit_date->format('d F Y')], filled(...)));

        return $request->query('view') === 'pdf'
            ? PdfPaper::show('hr.staff._paper_pdf', ['employee' => $employee, 'rows' => $rows, 'title' => 'Certificate of service', 'words' => 'This is to certify that the person named below was employed by us as follows.',
                'people' => [['For the employer', 'Name, position, signature and date', true]], 'institution' => Tenant::institution()], 'Certificate_'.$employee->emp_no.'.pdf')
            : view('hr.staff.certificate', ['employee' => $employee, 'rows' => $rows]);
    }

    /** @return array<string, list<mixed>> */
    private static function leavingRules(PayrollEmployee $employee, string $need): array
    {
        return [
            'last_day' => [$need, 'date_format:Y-m-d', 'after_or_equal:'.$employee->joining_date->toDateString()],
            'kind' => [$need, Rule::in(array_keys(StaffExit::KINDS))],
            'notice' => [$need, Rule::in(array_keys(StaffExit::NOTICE))],
            'days' => [$need, 'integer', 'in:5,6'],
        ];
    }

    /** The written particulars every employee must be given (section 15 of the Act). */
    public function particulars(Request $request, PayrollEmployee $employee): View|Response
    {
        $employee->load('branch');
        $allowances = PayrollEmployeePayhead::inForce($employee, today(), today())
            ->filter(fn ($item) => $item->payhead?->type === 'Earning' && $item->payhead->code !== 'BASIC');
        // Every text is made safe here: line breaks are the only HTML.
        $rows = [
            'Name' => e($employee->full_name), 'Age' => $employee->dob?->age ? $employee->dob->age.' years' : null, 'Sex' => e($employee->gender),
            'Permanent address' => e($employee->address), 'Place of recruitment' => e($employee->place_of_recruitment),
            'Job description' => nl2br(e(trim(($employee->designation ? $employee->designation."\n" : '').$employee->job_description))),
            'Date of commencement' => $employee->joining_date?->format('d F Y'),
            'Form and duration of the contract' => e(implode(', ', array_filter([$employee->employment_type, $employee->contract_ends_on ? 'until '.$employee->contract_ends_on->format('d F Y') : ($employee->employment_type === 'Permanent' ? 'no fixed end' : null)]))),
            'Place of work' => e($employee->branch?->name), 'Hours of work' => $employee->weekly_hours ? $employee->weekly_hours.' hours a week' : null,
            'Remuneration' => $employee->basic_salary > 0 ? 'TZS '.number_format($employee->basic_salary).' a month before tax' : null,
            'Benefits and allowances' => $allowances->map(fn ($item) => e($item->payhead->name).($item->amount > 0 ? ', TZS '.number_format($item->amount) : ''))->implode('<br>') ?: 'None',
            'Annual leave' => '28 consecutive days in each year of service',
        ];

        return $request->query('view') === 'pdf'
            ? PdfPaper::show('hr.staff._paper_pdf', ['employee' => $employee, 'rows' => $rows, 'title' => 'Particulars of employment',
                'people' => [['For the employer', 'Name, signature and date', true], ['Employee', $employee->full_name]], 'institution' => Tenant::institution()], 'Particulars_'.$employee->emp_no.'.pdf')
            : view('hr.staff.particulars', ['employee' => $employee, 'rows' => $rows]);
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

    private function form(PayrollEmployee $employee, ?JobApplicant $hired = null): View
    {
        return view('hr.staff.form', [
            'hired' => $hired,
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

    /** @return array<string, mixed> */
    private function validated(Request $request, ?PayrollEmployee $employee = null): array
    {
        $unique = fn (string $column) => Rule::unique('payroll_employees', $column)->where('institution_id', $employee?->institution_id ?? Tenant::currentId())->ignore($employee);

        $data = $request->validate([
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
            'basic_salary' => ['nullable', 'numeric', 'min:0'],
            'pay_method' => ['nullable', Rule::in(array_keys(MoneyPlaces::METHODS))],
            ...PayController::placeRules(null),
            'is_resident' => ['nullable', 'boolean'],
            'is_secondary' => ['nullable', 'boolean'],
            'work_days' => ['nullable', 'integer', 'in:5,6'],
            'nssf_no' => ['nullable', 'string', 'max:60'],
            'tin' => ['nullable', 'string', 'max:60'],
        ], ['user_id.unique' => 'This login already belongs to another employee.']);

        // These always have an answer; left alone they stay as they are.
        return array_filter($data, fn (mixed $value, string $key) => $value !== null || ! in_array($key, ['is_resident', 'is_secondary', 'pay_method'], true), ARRAY_FILTER_USE_BOTH);
    }
}
