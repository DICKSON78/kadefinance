<?php

namespace App\Http\Controllers;

use App\Models\PayrollEmployee;
use App\Models\PayrollExtra;
use App\Services\MonthExtras;
use App\Services\Payroll;
use App\Services\StaffRequests;
use App\Support\Csv;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Overtime, bonuses and other amounts of one month: one person, everybody, a file, or the hours in the attendance. */
class PayrollExtraController extends Controller
{
    /** Where the lines of a file wait in the session. */
    private const FILE = 'payroll.extras_file';

    public function __construct(private readonly MonthExtras $extras, private readonly Payroll $payroll) {}

    /** Left without a name, everyone gets it. */
    public function store(Request $request): RedirectResponse
    {
        $byHour = PayrollExtra::byTheHour((string) $request->input('kind'));
        $data = $request->validate([
            'payroll_month' => ['required', 'date_format:Y-m'],
            'employee_id' => [$byHour ? 'required' : 'nullable', Tenant::exists('payroll_employees')],
            'kind' => ['required', Rule::in(array_keys(PayrollExtra::KINDS))],
            'hours' => [$byHour ? 'required' : 'exclude', 'numeric', 'min:0.25', 'max:200'],
            'amount' => [$byHour ? 'exclude' : 'required', 'numeric', 'min:1'],
            // Whoever pays for a loss must be told the cause in writing (Cap. 366, s. 28(2)(b)).
            'note' => [PayrollExtra::takes((string) $request->input('kind')) ? 'required' : 'nullable', 'string', 'max:255'],
        ], ['note.required' => 'Write the cause. The employee must be given it in writing before anything is taken.'], ['employee_id' => 'employee']);
        $employees = isset($data['employee_id']) ? collect([PayrollEmployee::findOrFail($data['employee_id'])]) : $this->payroll->employees($data['payroll_month']);

        DB::transaction(function () use ($employees, $data, $request): void {
            foreach ($employees as $employee) {
                // What everybody gets alike may reach the one who writes it; its approval is still somebody else's.
                isset($data['employee_id']) && StaffRequests::ensureMayTouchPayOf($request->user(), $employee);
                $this->extras->add($employee, $data, $request->user());
            }
        });

        return $this->back($data['payroll_month'])->with('success', $data['kind'].' added for '.($employees->count() === 1 ? $employees->first()->full_name : $employees->count().' employees').'.');
    }

    /** The hours beyond the ordinary ones, to be agreed to. */
    public function attendance(Request $request): View
    {
        $month = $this->month($request);

        return view('payroll.extras_list', ['month' => $month, 'rows' => $this->extras->fromAttendance($month), 'isFile' => false]);
    }

    /** What is in the file is kept for its page; nothing is saved until somebody agrees there. */
    public function read(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt']]);
        try {
            $rows = $this->extras->read($request->file('file')->getRealPath(), $data['month']);
        } catch (\DomainException $problem) {
            throw ValidationException::withMessages(['file' => $problem->getMessage()]);
        }
        $request->session()->put(self::FILE, ['institution' => Tenant::require(), 'month' => $data['month'], 'rows' => $rows->map(fn (array $row) => [...Arr::except($row, 'employee'), 'employee_id' => $row['employee']?->id])->all()]);

        return redirect()->route('payroll.extras.file');
    }

    public function file(Request $request): View|RedirectResponse
    {
        $file = $request->session()->get(self::FILE);
        if ($file === null || $file['institution'] !== Tenant::require()) {
            return redirect()->route('payroll.index');
        }
        $staff = PayrollEmployee::with('pays')->whereKey(array_filter(array_column($file['rows'], 'employee_id')))->get()->keyBy('id');

        return view('payroll.extras_list', ['month' => $file['month'], 'isFile' => true, 'rows' => collect($file['rows'])->map(function (array $row) use ($staff, $file): array {
            $employee = $staff->get($row['employee_id']);

            return [...$row, 'employee' => $employee, 'amount' => $row['hours'] !== null && $row['problem'] === null ? PayrollExtra::price($employee, $file['month'], $row['kind'], (float) $row['hours']) : $row['amount']];
        })]);
    }

    /** An empty file with the right columns and everybody's number in it. */
    public function example(Request $request): StreamedResponse
    {
        $staff = $this->payroll->employees($this->month($request))->sortBy('emp_no');

        return Csv::download('payroll-extras.csv', collect([array_keys(MonthExtras::COLUMNS)])->concat($staff->values()->map(fn (PayrollEmployee $one, int $at) => [$one->emp_no, $at % 2 ? 'Bonus' : 'Overtime', $at % 2 ? '' : '4', $at % 2 ? '50000' : '', $one->full_name])));
    }

    public function many(Request $request): RedirectResponse
    {
        // One field for each line: PHP takes a thousand fields of a form and drops the rest without a word.
        $request->merge(['rows' => array_map(fn ($row) => is_string($row) ? json_decode($row, true) : null, (array) $request->input('rows'))]);
        $data = $request->validate([
            'payroll_month' => ['required', 'date_format:Y-m'],
            'rows' => ['required', 'array', 'max:900'],
            'rows.*' => ['required', 'array'],
            'rows.*.employee_id' => ['required', 'integer'],
            'rows.*.kind' => ['required', Rule::in(array_keys(PayrollExtra::KINDS))],
            'rows.*.hours' => ['nullable', 'numeric', 'min:0.25', 'max:200'],
            'rows.*.amount' => ['nullable', 'numeric', 'min:1'],
            'rows.*.note' => ['nullable', 'string', 'max:255'],
        ], ['rows.required' => 'Choose at least one line.']);
        $rows = $data['rows'];
        $staff = PayrollEmployee::with(['leaves', 'pays'])->whereKey(array_column($rows, 'employee_id'))->get()->keyBy('id');

        DB::transaction(function () use ($rows, $staff, $data, $request): void {
            foreach ($rows as $row) {
                $employee = $staff->get((int) $row['employee_id']) ?? abort(404);
                if (($row[PayrollExtra::byTheHour($row['kind']) ? 'hours' : 'amount'] ?? null) === null || (PayrollExtra::takes($row['kind']) && blank($row['note'] ?? null))) {
                    throw ValidationException::withMessages(['rows' => "{$row['kind']} of {$employee->full_name}: ".(PayrollExtra::takes($row['kind']) ? 'the amount and its cause are needed.' : 'the hours or the amount are missing.')]);
                }
                StaffRequests::ensureMayTouchPayOf($request->user(), $employee);
                $this->extras->add($employee, [...$row, 'payroll_month' => $data['payroll_month']], $request->user());
            }
        });

        $request->session()->forget(self::FILE);

        return $this->back($data['payroll_month'])->with('success', count($rows).' '.str('line')->plural(count($rows)).' added to '.$data['payroll_month'].'.');
    }

    private function month(Request $request): string
    {
        return $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? today()->format('Y-m');
    }

    private function back(string $month): RedirectResponse
    {
        return redirect()->to(route('payroll.index', ['month' => $month]).'#extras');
    }
}
