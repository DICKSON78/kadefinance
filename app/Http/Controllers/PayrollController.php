<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\Institution;
use App\Models\JournalEntryLine;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeePayhead;
use App\Models\PayrollExtra;
use App\Models\PayrollPayhead;
use App\Models\PayrollRun;
use App\Models\PayrollSalary;
use App\Models\PayrollSalaryBreakdown;
use App\Models\StaffLoan;
use App\Models\StatutoryPayment;
use App\Services\JournalPoster;
use App\Services\Payroll;
use App\Services\PdfPaper;
use App\Services\Signings;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PayrollController extends Controller
{
    /** Payhead category => what the payslip calls it. */
    private const STATUTORY = [
        'stat-paye' => 'PAYE', 'stat-nssf-emp' => 'NSSF employee', 'stat-emp-nssf' => 'NSSF employer', 'stat-emp-sdl' => 'SDL', 'stat-emp-wcf' => 'WCF', 'heslb' => 'HESLB', 'lender' => 'Other lenders',
    ];

    /** Who each contribution is paid to. */
    private const BODIES = [
        'tra' => ['PAYE and SDL to TRA', ['stat-paye', 'stat-emp-sdl']],
        'nssf' => ['NSSF, both shares', ['stat-nssf-emp', 'stat-emp-nssf']],
        'wcf' => ['WCF', ['stat-emp-wcf']],
        'heslb' => ['HESLB loans', ['heslb']],
        'lenders' => ['Other lenders', ['lender']],
    ];

    public function index(Request $request, Payroll $payroll): View
    {
        $month = $request->input('month', PayrollSalary::query()->max('payroll_month') ?? now()->format('Y-m'));

        $salaries = PayrollSalary::with(['employee', 'run'])
            ->where('payroll_month', $month)
            ->latest('id')
            ->get();
        $counted = $salaries->where('status', '!=', 'Cancelled');

        return view('payroll.index', [
            'departments' => $counted->groupBy(fn (PayrollSalary $salary) => $salary->employee?->department ?: 'No department')->sortKeys(),
            'month' => $month,
            'signing' => Tenant::institution() ? app(Signings::class)->state('payroll', Tenant::institution(), $request->user(), $month) : null,
            'papers' => Tenant::institution() ? app(Signings::class)->papers('payroll', Tenant::institution(), $month) : collect(),
            'extras' => PayrollExtra::with('employee')->where('payroll_month', $month)->latest('id')->get(),
            'employees' => $payroll->employees($month)->sortBy('first_name'),
            'salaries' => $salaries,
            'runs' => PayrollRun::latest('id')->take(10)->get(),
            'stats' => [
                'employees' => PayrollEmployee::where('status', 'Active')->count(),
                'gross' => $counted->sum('gross_pay'),
                'ded' => $counted->sum('total_deductions'),
                'net' => $counted->sum('net_pay'),
                'month' => $month,
            ],
        ]);
    }

    /**
     * Payroll bank file export for approved salaries in a given month.
     * Produces a fixed-width bank payment file (account-information + names +
     * net amounts) suitable for bank bulk-upload, plus a CSV companion.
     */
    public function bankFile(Request $request)
    {
        $month = $request->input('month', now()->format('Y-m'));
        $format = $request->input('format', 'csv');

        $salaries = PayrollSalary::with('employee')
            ->where('payroll_month', $month)
            ->whereIn('status', ['Approved', 'Paid'])
            ->get()
            ->filter(fn ($s) => $s->employee);

        if ($salaries->isEmpty()) {
            return back()->withErrors(['general' => 'No approved/paid salaries for '.$month.' to export.']);
        }

        $rows = $salaries->map(fn ($s) => [
            'bank' => strtoupper(preg_replace('/[^A-Za-z0-9 ]/', '', (string) ($s->employee->bank_name ?? 'BANK'))),
            'account_no' => (string) preg_replace('/[^0-9]/', '', (string) ($s->employee->bank_account_no ?? '')),
            'full_name' => strtoupper($s->employee->full_name),
            'net_pay' => number_format((float) $s->net_pay, 2, '.', ''),
        ]);

        if ($format === 'txt') {
            $out = '';
            foreach ($rows as $r) {
                if ($r['account_no'] === '' || (float) $r['net_pay'] <= 0) {
                    continue;
                }
                $out .= str_pad($r['account_no'], 12)
                    .'|'.str_pad($r['full_name'], 40)
                    .'|'.str_pad($r['net_pay'], 15)."\n";
            }

            return response($out)->withHeaders([
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="PayrollBankFile_'.$month.'.txt"',
            ]);
        }

        $out = "\xEF\xBB\xBF";
        $out .= "Bank,Account No,Full Name,Net Pay (TZS)\n";
        foreach ($rows as $r) {
            $out .= $this->csvCell($r['bank']).','
                .$this->csvCell($r['account_no']).','
                .$this->csvCell($r['full_name']).','
                .$r['net_pay']."\n";
        }

        return response($out)->withHeaders([
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="PayrollBankFile_'.$month.'.csv"',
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

    /** What approved salaries of a month owe the tax authority and the funds, per employee. */
    public function statutory(Request $request): View
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = $request->query('month') ?? now()->format('Y-m');

        $rows = PayrollSalary::where('payroll_month', $month)->whereIn('status', ['Approved', 'Paid'])
            ->with(['employee', 'breakdowns.payhead', 'breakdowns.staffLoan'])->get()
            ->map(fn (PayrollSalary $salary): array => [
                'employee' => $salary->employee,
                'gross' => (float) $salary->gross_pay,
                'amounts' => $salary->breakdowns->filter(fn ($item) => $item->dueTo() !== null)->groupBy(fn ($item) => $item->dueTo())->map(fn ($items) => (float) $items->sum('amount')),
            ]);

        return view('payroll.statutory', [
            'month' => $month, 'rows' => $rows, 'columns' => self::STATUTORY,
            'bodies' => self::BODIES, 'due' => $this->statutoryDue($month),
            'payments' => StatutoryPayment::where('payroll_month', $month)->latest('paid_on')->latest('id')->get(),
        ]);
    }

    /** Hand over to TRA, the funds or a lender what is still due for the month. */
    public function statutoryPay(Request $request, JournalPoster $journals): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'body' => ['required', Rule::in(array_keys(self::BODIES))],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['required', 'in:Bank,Mobile_Money,Cash'],
            'reference_no' => ['nullable', 'string', 'max:100'],
        ]);

        $amount = DB::transaction(function () use ($data, $request, $journals): float {
            // Two people paying at once must not hand over the same money twice.
            Institution::whereKey(Tenant::currentId())->lockForUpdate()->first();
            $amounts = array_filter(array_intersect_key($this->statutoryDue($data['month']), array_flip(self::BODIES[$data['body']][1])), fn (float $left) => $left > 0);
            if ($amounts === []) {
                return 0;
            }

            $payment = StatutoryPayment::create([
                'payroll_month' => $data['month'], 'body' => $data['body'], 'amounts' => $amounts, 'amount' => round(array_sum($amounts), 2),
                'paid_on' => $data['paid_on'], 'payment_method' => $data['payment_method'], 'reference_no' => $data['reference_no'] ?? null, 'created_by' => $request->user()->id,
            ]);
            $journals->post($journals->statutoryPayment($payment, PayrollPayhead::whereIn('category', array_keys($amounts))->get()->keyBy('category')));
            AuditLog::record('PAY', $payment, $payment->reference_no, self::BODIES[$data['body']][0].' for '.$data['month'].', TZS '.number_format($payment->amount));

            return $payment->amount;
        });

        return back()->with($amount ? 'success' : 'error', $amount ? 'TZS '.number_format($amount).' recorded as paid.' : 'Nothing is due for that month.');
    }

    /** @return array<string, float> What the approved salaries of the month still owe, by contribution. */
    private function statutoryDue(string $month): array
    {
        $owed = PayrollSalaryBreakdown::whereHas('salary', fn ($salary) => $salary->where('payroll_month', $month)->whereIn('status', ['Approved', 'Paid']))
            ->with(['payhead', 'staffLoan'])->get()->filter(fn ($item) => $item->dueTo() !== null)->groupBy(fn ($item) => $item->dueTo())->map(fn ($items) => (float) $items->sum('amount'));
        $paid = StatutoryPayment::where('payroll_month', $month)->get()->pluck('amounts');

        return collect(self::STATUTORY)->map(fn ($label, string $category) => round($owed->get($category, 0) - $paid->sum(fn (array $amounts) => $amounts[$category] ?? 0), 2))->all();
    }

    public function payheads()
    {
        return view('payroll.payheads', [
            'payheads' => PayrollPayhead::with('coa')->latest('id')->get(),
            'coas' => Coa::orderBy('code')->get(),
        ]);
    }

    public function payheadsStore(Request $request)
    {
        $data = $request->validate([
            'id' => ['nullable', Tenant::exists('payroll_payheads')],
            'code' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'in:Earning,Deduction'],
            'category' => ['nullable', 'string', 'max:60'],
            'is_taxable' => ['nullable', 'boolean'],
            'is_pf_applicable' => ['nullable', 'boolean'],
            'default_amount' => ['nullable', 'numeric', 'min:0'],
            'is_percentage' => ['nullable', 'boolean'],
            'percentage_of' => ['nullable', Tenant::exists('payroll_payheads')],
            'percentage_value' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'coa_id' => ['nullable', Tenant::exists('coas')],
            'status' => ['nullable', 'string', 'max:20'],
        ]);

        $isNew = empty($request->input('id'));
        // An empty box is not sent at all, so its absence is the answer.
        $data = [...$data, 'is_taxable' => $request->boolean('is_taxable'), 'is_pf_applicable' => $request->boolean('is_pf_applicable')];

        $payhead = $isNew
            ? PayrollPayhead::create(array_merge($data, [
                'is_percentage' => $request->boolean('is_percentage'),
                'status' => $data['status'] ?? 'Active',
                'institution_id' => Tenant::currentId(),
                'created_by' => $request->user()?->id,
            ]))
            : tap(PayrollPayhead::findOrFail($request->input('id')))->update(array_merge($data, [
                'is_percentage' => $request->boolean('is_percentage'),
            ]));

        AuditLog::create([
            'user_id' => $request->user()->id,
            'username' => $request->user()->name,
            'action' => $isNew ? 'CREATE' : 'UPDATE',
            'entity_type' => 'PayrollPayhead',
            'entity_id' => $payhead->id,
            'entity_code' => $payhead->code,
            'summary' => ($isNew ? 'Created' : 'Updated').' payhead '.$payhead->name,
            'old_values' => $isNew ? [] : $payhead->getOriginal(),
            'new_values' => $payhead->getAttributes(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->header('User-Agent'),
            'institution_id' => $payhead->institution_id,
        ]);

        return redirect()->route('payroll.payheads')->with('success', 'Payhead "'.$payhead->name.'" '.($isNew ? 'created.' : 'updated.'));
    }

    public function payheadsToggle(Request $request, PayrollPayhead $payhead)
    {
        $payhead->update(['status' => $payhead->status === 'Active' ? 'Inactive' : 'Active']);

        return redirect()->route('payroll.payheads')
            ->with('success', 'Payhead "'.$payhead->name.'" '.($payhead->status === 'Active' ? 'activated.' : 'deactivated.'));
    }

    public function payStructure(PayrollEmployee $employee)
    {
        return view('payroll.pay_structure', [
            'employee' => $employee,
            'payheads' => PayrollPayhead::where('status', 'Active')->orderBy('name')->get(),
            'assigns' => $employee->payheads()->with('payhead')->latest('id')->get(),
        ]);
    }

    public function payStructureStore(Request $request, PayrollEmployee $employee)
    {
        $data = $request->validate([
            'payhead_id' => ['required', Tenant::exists('payroll_payheads')],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);

        $from = CarbonImmutable::parse($data['effective_from'] ?? today());
        DB::transaction(function () use ($employee, $data, $from, $request): void {
            // The old amount goes on until the day before the new one starts.
            PayrollEmployeePayhead::where('employee_id', $employee->id)->where('payhead_id', $data['payhead_id'])->where('is_active', true)
                ->where(fn ($query) => $query->whereNull('effective_from')->orWhereDate('effective_from', '<', $from))
                ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from))
                ->update(['effective_to' => $from->subDay()]);
            $same = PayrollEmployeePayhead::where('employee_id', $employee->id)->where('payhead_id', $data['payhead_id'])->whereDate('effective_from', $from)->first() ?? new PayrollEmployeePayhead;
            $same->fill(['employee_id' => $employee->id, 'payhead_id' => $data['payhead_id'], 'effective_from' => $from, 'effective_to' => $data['effective_to'] ?? null, 'amount' => $data['amount'] ?? 0, 'is_active' => true, 'created_by' => $request->user()->id])->save();
            app(Payroll::class)->refreshDrafts(null, $employee->id);
        });

        return redirect()->route('payroll.pay_structure', $employee)
            ->with('success', 'Pay structure updated.');
    }

    /** The last day an employee gets a payhead. */
    public function payStructureStop(Request $request, PayrollEmployee $employee, PayrollEmployeePayhead $assign): RedirectResponse
    {
        abort_unless($assign->employee_id === $employee->id, 404);
        $assign->update($request->validate(['effective_to' => ['required', 'date']]));
        app(Payroll::class)->refreshDrafts(null, $employee->id);
        AuditLog::record('UPDATE', $assign, $employee->emp_no, "{$assign->payhead->name} of {$employee->full_name} stops after ".$assign->effective_to->format('d M Y'));

        return back()->with('success', $assign->payhead->name.' stops after '.$assign->effective_to->format('d M Y').'.');
    }

    public function process(Request $request, Payroll $payroll): RedirectResponse
    {
        $month = $request->validate(['payroll_month' => ['required', 'date_format:Y-m']])['payroll_month'];
        if ($payroll->employees($month)->isEmpty()) {
            return back()->withErrors(['general' => 'No active employees for '.$month]);
        }
        $created = $payroll->run($month);

        return redirect()->route('payroll.index', ['month' => $month])
            ->with($created ? 'success' : 'info', $created ? "Payroll processed for {$month}: {$created} ".str('salary')->plural($created).' created.' : "Everyone already has a salary for {$month}.");
    }

    /** After a change to a salary, an allowance or attendance. */
    public function recalculate(Request $request, Payroll $payroll): RedirectResponse
    {
        $month = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];
        $count = $payroll->refreshDrafts($month);

        return redirect()->route('payroll.index', ['month' => $month])->with('success', $count.' drafts worked out again.');
    }

    /** Overtime, bonuses and other amounts of one month. Left without a name, everyone gets it. */
    public function extraStore(Request $request, Payroll $payroll): RedirectResponse
    {
        $byHour = PayrollExtra::byTheHour((string) $request->input('kind'));
        $data = $request->validate([
            'payroll_month' => ['required', 'date_format:Y-m'],
            'employee_id' => [$byHour ? 'required' : 'nullable', Tenant::exists('payroll_employees')],
            'kind' => ['required', Rule::in(array_keys(PayrollExtra::KINDS))],
            'hours' => [$byHour ? 'required' : 'exclude', 'numeric', 'min:0.25', 'max:200'],
            'amount' => [$byHour ? 'exclude' : 'required', 'numeric', 'min:1'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], ['employee_id' => 'employee']);
        $employees = isset($data['employee_id']) ? collect([PayrollEmployee::findOrFail($data['employee_id'])]) : $payroll->employees($data['payroll_month']);

        DB::transaction(function () use ($employees, $data, $payroll, $byHour, $request): void {
            foreach ($employees as $employee) {
                $payroll->ensureOpen($employee, $data['payroll_month']);
                PayrollExtra::ensureHoursAllowed($employee, $data['payroll_month'], $data['kind'], (float) ($data['hours'] ?? 0));
                $extra = PayrollExtra::create([
                    ...$data, 'employee_id' => $employee->id, 'institution_id' => $employee->institution_id, 'created_by' => $request->user()->id,
                    'amount' => $byHour ? PayrollExtra::price($employee, $data['kind'], (float) $data['hours']) : $data['amount'],
                ]);
                AuditLog::record('CREATE', $extra, $employee->emp_no, "{$extra->kind} of TZS ".number_format((float) $extra->amount)." for {$employee->full_name}, {$extra->payroll_month}");
            }
        });

        return redirect()->to(route('payroll.index', ['month' => $data['payroll_month']]).'#extras')->with('success', $data['kind'].' added for '.($employees->count() === 1 ? $employees->first()->full_name : $employees->count().' employees').'.');
    }

    public function loanStore(Request $request, PayrollEmployee $employee): RedirectResponse
    {
        $data = $request->validate(StaffLoan::rules());
        $loan = StaffLoan::create([...$data, 'employee_id' => $employee->id, 'institution_id' => $employee->institution_id, 'status' => 'Active', 'created_by' => $request->user()->id]);
        AuditLog::record('CREATE', $loan, $employee->emp_no, "{$loan->lender} loan of {$employee->full_name} is taken from the salary");

        return redirect()->to(route('hr.staff.show', $employee).'#pay')->with('success', $loan->lender.' loan added.');
    }

    public function salaryApprove(Request $request, PayrollSalary $salary)
    {
        if (app(Signings::class)->isOn('payroll')) {
            return back()->withErrors(['general' => 'Salaries are signed here for the whole month. The last signature approves them.']);
        }
        if ($salary->status !== 'Draft') {
            return back()->withErrors(['general' => 'Only draft salaries can be approved.']);
        }

        $journal = DB::transaction(fn () => app(Payroll::class)->approve($salary, $request->user()->id));

        return redirect()->route('payroll.index', ['month' => $salary->payroll_month])
            ->with('success', 'Salary approved and posted to accounting'.($journal ? " (JE {$journal->journal_no})." : '.'));
    }

    /** Approve every draft of the month, all or none. */
    public function approveAll(Request $request): RedirectResponse
    {
        if (app(Signings::class)->isOn('payroll')) {
            return back()->withErrors(['general' => 'Salaries are signed here for the whole month. The last signature approves them.']);
        }
        $month = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];

        $count = DB::transaction(function () use ($month, $request): int {
            $drafts = PayrollSalary::where('payroll_month', $month)->where('status', 'Draft')->with('employee')->lockForUpdate()->get();
            $drafts->each(fn (PayrollSalary $salary) => app(Payroll::class)->approve($salary, $request->user()->id));

            return $drafts->count();
        });

        return redirect()->route('payroll.index', ['month' => $month])
            ->with($count ? 'success' : 'error', $count ? $count.' salaries approved and posted to accounting.' : 'There are no draft salaries for '.$month.'.');
    }

    public function salaryPaid(Request $request, PayrollSalary $salary)
    {
        $data = $request->validate(['payment_mode' => ['nullable', 'in:Bank,Cash,Mobile Money']]);

        if ($salary->status !== 'Approved') {
            return back()->withErrors(['general' => 'Only approved salaries can be paid.']);
        }

        DB::transaction(fn () => $this->paySalary($salary, $data['payment_mode'] ?? 'Bank', $request->user()->id));

        return redirect()->route('payroll.index', ['month' => $salary->payroll_month])
            ->with('success', 'Salary paid to '.$salary->employee->full_name.'.');
    }

    /** Mark every approved salary of the month as paid, for example once the bank has run the bank file. */
    public function payAll(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'payment_mode' => ['required', 'in:Bank,Cash,Mobile Money']]);

        $paid = DB::transaction(function () use ($data, $request) {
            $approved = PayrollSalary::where('payroll_month', $data['month'])->where('status', 'Approved')->with('employee')->lockForUpdate()->get();

            return $approved->each(fn (PayrollSalary $salary) => $this->paySalary($salary, $data['payment_mode'], $request->user()->id));
        });

        return redirect()->route('payroll.index', ['month' => $data['month']])
            ->with($paid->isEmpty() ? 'error' : 'success', $paid->isEmpty() ? 'There are no approved salaries waiting for '.$data['month'].'.' : $paid->count().' salaries paid, TZS '.number_format((float) $paid->sum('net_pay')).'.');
    }

    private function paySalary(PayrollSalary $salary, string $mode, int $userId): void
    {
        $salary->update(['status' => 'Paid', 'payment_date' => today(), 'payment_mode' => $mode]);

        // Salaries approved before payables existed already took the money out of the bank.
        $owes = JournalEntryLine::where('journal_id', $salary->journal_id)
            ->whereHas('coa', fn ($query) => $query->where('code', JournalPoster::SALARIES_PAYABLE))->exists();

        if ($owes) {
            $journals = app(JournalPoster::class);
            $journals->post($journals->salaryPaid($salary, $userId));
        }
    }

    public function salaryCancel(Request $request, PayrollSalary $salary)
    {
        if ($salary->status === 'Draft') {
            $salary->update(['status' => 'Cancelled']);
            $msg = 'Salary cancelled for '.$salary->employee->full_name.'.';
        } else {
            $msg = 'Only draft salaries can be cancelled.';
        }

        return redirect()->route('payroll.index', ['month' => $salary->payroll_month])
            ->with($salary->status === 'Cancelled' ? 'success' : 'error', $msg);
    }

    public function payslip(Request $request, PayrollSalary $salary): View|Response
    {
        $salary->load(['employee', 'breakdowns.payhead', 'run']);

        return $request->query('view') === 'pdf' ? self::payslipPdf($salary) : view('payroll.payslip', ['salary' => $salary]);
    }

    public static function payslipPdf(PayrollSalary $salary): Response
    {
        return PdfPaper::download('payroll.payslip_pdf', ['salary' => $salary, 'institution' => Tenant::institution(), 'signing' => app(Signings::class)->ofSalary($salary)], 'Payslip_'.$salary->employee->emp_no.'_'.$salary->payroll_month.'.pdf', 'landscape', 'A5');
    }
}
