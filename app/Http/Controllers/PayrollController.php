<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\Loan;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeePayhead;
use App\Models\PayrollExtra;
use App\Models\PayrollPayhead;
use App\Models\PayrollRun;
use App\Models\PayrollSalary;
use App\Models\StaffLoan;
use App\Models\StatutoryPayment;
use App\Services\Payroll;
use App\Services\Payslips;
use App\Services\PdfPaper;
use App\Services\Signings;
use App\Services\StaffRequests;
use App\Services\StatutoryReturns;
use App\Support\Csv;
use App\Support\MoneyPlaces;
use App\Support\PayRules;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController extends Controller
{
    public function index(Request $request, Payroll $payroll): View
    {
        $month = $request->input('month', PayrollSalary::query()->max('payroll_month') ?? now()->format('Y-m'));

        $salaries = PayrollSalary::with(['employee', 'run'])
            ->where('payroll_month', $month)
            ->latest('id')
            ->get();
        $counted = $salaries->where('status', '!=', 'Cancelled');
        [$drafts, $approved, $paid] = array_map(fn (string $status) => $salaries->where('status', $status), ['Draft', 'Approved', 'Paid']);
        [$columns, $changes] = $counted->isEmpty() ? [[], collect()] : app(PayrollReportController::class)->changes($month);
        $asked = $request->query('step');

        return view('payroll.index', [
            'month' => $month,
            'step' => in_array($asked, ['prepare', 'check', 'approve', 'pay'], true) ? $asked : match (true) {
                $counted->isEmpty() => 'prepare', $drafts->isNotEmpty() => 'check', default => 'pay',
            },
            'signing' => Tenant::institution() ? app(Signings::class)->state('payroll', Tenant::institution(), $request->user(), $month) : null,
            'papers' => Tenant::institution() ? app(Signings::class)->papers('payroll', Tenant::institution(), $month) : collect(),
            'extras' => PayrollExtra::with('employee')->where('payroll_month', $month)->latest('id')->get(),
            'employees' => $payroll->employees($month)->sortBy('first_name'),
            'problems' => $payroll->problems($month),
            'changes' => $changes->sortByDesc(fn (array $row) => abs($row['cells']['Change']))->values(),
            'older' => PayrollSalary::where('status', 'Draft')->where('payroll_month', '<', $month)->selectRaw('payroll_month, count(*) as people')->groupBy('payroll_month')->orderBy('payroll_month')->pluck('people', 'payroll_month'),
            'waiting' => $this->waiting($approved),
            'onPaper' => $paid->filter(Payslips::onPaper(...))->count(),
            'salaries' => $salaries, 'drafts' => $drafts, 'approved' => $approved, 'paid' => $paid,
            'runs' => PayrollRun::latest('payroll_month')->latest('id')->take(12)->get(),
            'states' => PayrollSalary::where('status', '!=', 'Cancelled')->selectRaw('payroll_run_id, status, count(*) as people')->groupBy('payroll_run_id', 'status')->toBase()->get()->groupBy('payroll_run_id')->map(fn (Collection $rows) => $rows->pluck('people', 'status')),
            'stats' => [
                'employees' => PayrollEmployee::where('status', 'Active')->count(),
                'gross' => $counted->sum('gross_pay'),
                'net' => $counted->sum('net_pay'),
            ],
        ]);
    }

    /**
     * Where the salaries still to be paid go, and who has no place written down.
     *
     * @param  Collection<int, PayrollSalary>  $salaries
     * @return array{methods: array<string, array{int, float}>, without: Collection<int, PayrollSalary>}
     */
    private function waiting(Collection $salaries): array
    {
        [$ready, $without] = $salaries->partition(fn (PayrollSalary $salary) => $salary->employee?->canBePaidBy((string) $salary->employee->pay_method));

        return ['methods' => $ready->groupBy(fn (PayrollSalary $salary) => $salary->employee->pay_method)->map(fn (Collection $rows) => [$rows->count(), (float) $rows->sum('net_pay')])->all(), 'without' => $without];
    }

    /** The list a bank or a phone company pays from: salaries approved and not paid yet, each to the place written on the file of the employee. */
    public function bankFile(Request $request): Response|StreamedResponse|RedirectResponse
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'format' => ['nullable', 'in:csv,txt,phone']]);
        $month = $data['month'] ?? now()->format('Y-m');
        $format = $data['format'] ?? 'csv';
        $method = $format === 'phone' ? 'Mobile_Money' : 'Bank';
        $salaries = PayrollSalary::with('employee')->where('payroll_month', $month)->where('status', 'Approved')->where('net_pay', '>', 0)->get()
            ->filter(fn (PayrollSalary $salary) => $salary->employee?->pay_method === $method && $salary->employee->canBePaidBy($method))->sortBy(fn (PayrollSalary $salary) => $salary->employee->full_name)->values();

        if ($salaries->isEmpty()) {
            return back()->withErrors(['general' => "Nobody is waiting to be paid by {$this->methodName($method)} for {$month}. A file holds only approved salaries that are not paid yet, of people whose ".($method === 'Bank' ? 'bank account' : 'mobile money number').' is written down.']);
        }
        $name = fn (PayrollSalary $salary): string => strtoupper($salary->employee->full_name);
        $amount = fn (PayrollSalary $salary): string => number_format((float) $salary->net_pay, 2, '.', '');
        $account = fn (PayrollSalary $salary): string => strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $salary->employee->bank_account_no));
        $bank = fn (PayrollSalary $salary): string => strtoupper((string) preg_replace('/[^A-Za-z0-9 ]/', '', (string) $salary->employee->bank_name));
        AuditLog::record('EXPORT', Tenant::institution(), $month, $salaries->count().' salaries of '.$month.' in a '.($method === 'Bank' ? 'bank' : 'mobile money').' file, TZS '.number_format((float) $salaries->sum('net_pay')));

        if ($format === 'txt') {
            return response($salaries->map(fn (PayrollSalary $salary) => str_pad($account($salary), 20).'|'.str_pad($name($salary), 40).'|'.str_pad($amount($salary), 15)."\n")->implode(''))
                ->withHeaders(['Content-Type' => 'text/plain; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="PayrollBankFile_'.$month.'.txt"']);
        }

        return $method === 'Mobile_Money'
            ? Csv::download("PayrollPhoneFile_{$month}.csv", collect([['Network', 'Phone', 'Full Name', 'Net Pay (TZS)', 'Reference']])->concat($salaries->map(fn (PayrollSalary $salary) => [MoneyPlaces::name('Mobile_Money', $salary->employee->phone_network), MoneyPlaces::phone($salary->employee->phone_money_no), $name($salary), $amount($salary), 'SAL-'.$salary->id])))
            : Csv::download("PayrollBankFile_{$month}.csv", collect([['Bank', 'Account No', 'Full Name', 'Net Pay (TZS)', 'Branch', 'Reference']])->concat($salaries->map(fn (PayrollSalary $salary) => [$bank($salary), $account($salary), $name($salary), $amount($salary), $salary->employee->bank_branch, 'SAL-'.$salary->id])));
    }

    private function methodName(string $method): string
    {
        return $method === 'Mobile_Money' ? 'phone' : 'bank';
    }

    /** What approved salaries of a month owe the tax authority and the funds, per employee. */
    public function statutory(Request $request, StatutoryReturns $returns): View
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = $request->query('month') ?? now()->format('Y-m');
        $rows = $returns->salaries($month)->map(fn (PayrollSalary $salary): array => [
            'employee' => $salary->employee, 'gross' => (float) $salary->gross_pay, 'amounts' => $returns->amounts(collect([$salary])),
        ]);
        $heslb = PayRules::settings(Tenant::currentId())['heslb_day'];

        return view('payroll.statutory', [
            'month' => $month, 'rows' => $rows, 'columns' => StatutoryReturns::CATEGORIES, 'bodies' => StatutoryReturns::BODIES, 'due' => $returns->due($month),
            'dueOn' => array_map(fn (string $body) => PayRules::dueOn($body, $month, $heslb), array_combine(array_keys(StatutoryReturns::BODIES), array_keys(StatutoryReturns::BODIES))),
            'payments' => StatutoryPayment::where('payroll_month', $month)->latest('paid_on')->latest('id')->get(),
        ]);
    }

    /** Hand over to TRA, the funds or a lender what is still due for the month. */
    public function statutoryPay(Request $request, StatutoryReturns $returns): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'body' => ['required', Rule::in(array_keys(StatutoryReturns::BODIES))],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['required', 'in:Bank,Mobile_Money,Cash'],
            'reference_no' => ['nullable', 'string', 'max:100'],
        ]);
        $amount = $returns->pay(Tenant::require(), $data, $request->user()->id);

        return back()->with($amount ? 'success' : 'error', $amount ? 'TZS '.number_format($amount).' recorded as paid.' : 'Nothing is due for that month.');
    }

    public function statutoryReverse(Request $request, StatutoryPayment $payment, StatutoryReturns $returns): RedirectResponse
    {
        $returns->reverse($payment, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $request->user()->id);

        return back()->with('success', 'Reversed. TZS '.number_format($payment->amount).' is due again.');
    }

    /** The list of employees behind one payment, ready for the return of that body. */
    public function statutoryFile(Request $request, string $body, StatutoryReturns $returns): StreamedResponse
    {
        $month = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];

        return Csv::download(strtoupper($body)."_{$month}.csv", $returns->file($body, $month));
    }

    /** What an employee earned and paid in tax in a year, for their own return or a bank. */
    public function yearPaper(PayrollEmployee $employee, int $year, StatutoryReturns $returns): Response
    {
        return self::yearPdf($employee, $year, $returns);
    }

    public static function yearPdf(PayrollEmployee $employee, int $year, StatutoryReturns $returns): Response
    {
        $months = $returns->year($employee->id, $year);
        abort_if($months->isEmpty(), 404, 'There is no approved salary in '.$year.'.');

        return PdfPaper::show('payroll.year_pdf', ['employee' => $employee, 'year' => $year, 'months' => $months, 'institution' => Tenant::institution()], "Pay_{$employee->emp_no}_{$year}.pdf");
    }

    public function payheads()
    {
        return view('payroll.payheads', [
            'payheads' => PayrollPayhead::with(['coa', 'rates', 'percentageOf'])->latest('id')->get(),
            'month' => now()->format('Y-m'),
            'coas' => Coa::orderBy('code')->get(),
            'earnings' => PayrollPayhead::where('type', 'Earning')->orderBy('name')->get(['id', 'name']),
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
        $known = $isNew ? null : PayrollPayhead::findOrFail($request->input('id'));
        if ($known && str_starts_with((string) $known->category, 'stat-')) {
            // What it is to the law stays; its rate and account can be corrected.
            $data = [...$data, 'category' => $known->category, 'type' => $known->type, 'code' => $known->code];
        } elseif (($data['category'] ?? null) !== null && $data['category'] !== $known?->category && ! in_array($data['category'], PayrollPayhead::CATEGORIES[$data['type']], true)) {
            throw ValidationException::withMessages(['category' => 'Choose a category from the list.']);
        }
        // An empty box is not sent at all, so its absence is the answer.
        $data = [...$data, 'is_taxable' => $request->boolean('is_taxable'), 'is_pf_applicable' => $request->boolean('is_pf_applicable')];

        $payhead = $isNew
            ? PayrollPayhead::create(array_merge($data, [
                'is_percentage' => $request->boolean('is_percentage'),
                'status' => $data['status'] ?? 'Active',
                'institution_id' => Tenant::currentId(),
                'created_by' => $request->user()?->id,
            ]))
            : tap($known)->fill(array_merge($data, ['is_percentage' => $request->boolean('is_percentage')]));
        $isNew || $payhead->save();

        AuditLog::record($isNew ? 'CREATE' : 'UPDATE', $payhead, $payhead->code, ($isNew ? 'Created' : 'Updated').' payhead '.$payhead->name.($isNew ? '' : AuditLog::changes($payhead)));

        return redirect()->route('payroll.payheads')->with('success', 'Payhead "'.$payhead->name.'" '.($isNew ? 'created.' : 'updated.'));
    }

    public function payheadsToggle(Request $request, PayrollPayhead $payhead)
    {
        $payhead->update(['status' => $payhead->status === 'Active' ? 'Inactive' : 'Active']);
        AuditLog::record('UPDATE', $payhead, $payhead->code, 'Payhead '.$payhead->name.' switched '.($payhead->status === 'Active' ? 'on' : 'off'));

        return redirect()->route('payroll.payheads')
            ->with('success', 'Payhead "'.$payhead->name.'" '.($payhead->status === 'Active' ? 'activated.' : 'deactivated.'));
    }

    public function payStructure(PayrollEmployee $employee)
    {
        return view('payroll.pay_structure', [
            'employee' => $employee,
            'payheads' => PayrollPayhead::where('status', 'Active')->orderBy('name')->get(),
            'assigns' => $employee->payheads()->with(['payhead.rates', 'payhead.percentageOf'])->latest('id')->get(),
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

        StaffRequests::ensureMayTouchPayOf($request->user(), $employee);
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
            AuditLog::record('UPDATE', $employee, $employee->emp_no, "{$same->payhead->name} of {$employee->full_name}".($same->amount > 0 ? ', TZS '.number_format((float) $same->amount) : '').' from '.$from->format('d M Y'));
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
        if ($month > ($last = today()->addMonthNoOverflow()->format('Y-m'))) {
            return back()->withErrors(['general' => "{$month} is too far ahead. Salaries can be prepared up to {$last}."]);
        }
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

    public function loanStore(Request $request, PayrollEmployee $employee): RedirectResponse
    {
        if (filled($request->input('loan_no'))) {
            return $this->ownLoanStore($request, $employee);
        }
        $data = $request->validate(StaffLoan::rules());
        $loan = StaffLoan::create([...$data, 'employee_id' => $employee->id, 'institution_id' => $employee->institution_id, 'status' => 'Active', 'created_by' => $request->user()->id]);
        AuditLog::record('CREATE', $loan, $employee->emp_no, "{$loan->lender} loan of {$employee->full_name} is taken from the salary");

        return redirect()->to(route('hr.staff.show', $employee).'#pay')->with('success', $loan->lender.' loan added.');
    }

    /** The employee borrowed from this institution: each installment that falls due is kept back from the salary. */
    private function ownLoanStore(Request $request, PayrollEmployee $employee): RedirectResponse
    {
        $data = $request->validate(['loan_no' => ['required', 'string', 'max:60'], 'first_month' => ['required', 'date_format:Y-m'], 'agreed' => ['accepted']], ['agreed.accepted' => 'The employee must agree in writing before anything is taken from the salary.']);
        $loan = Loan::where('loan_no', trim($data['loan_no']))->with('client')->first();
        $same = fn (?string $one, ?string $other): bool => filled($one) && preg_replace('/\W/', '', mb_strtolower((string) $one)) === preg_replace('/\W/', '', mb_strtolower((string) $other));
        $problem = match (true) {
            $loan === null => "There is no loan {$data['loan_no']}.",
            ! in_array($loan->status, ['Disbursed', 'Active'], true) => "{$loan->loan_no} is not running.",
            $loan->isForeign() => "{$loan->loan_no} is in another currency, so it cannot be taken from a salary in shillings.",
            ! ($same($loan->client?->id_number, $employee->id_number) || (MoneyPlaces::phone($loan->client?->phone) !== null && MoneyPlaces::phone($loan->client->phone) === MoneyPlaces::phone($employee->phone))) => "{$loan->loan_no} belongs to {$loan->client?->full_name}. The ID number or the phone of the client must be the same as on the staff file.",
            StaffLoan::where('loan_id', $loan->id)->where('status', 'Active')->exists() => "{$loan->loan_no} is already taken from the salary.",
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages(['loan_no' => $problem]);
        }
        $own = StaffLoan::create(['lender' => $loan->loan_no, 'loan_id' => $loan->id, 'first_month' => $data['first_month'], 'employee_id' => $employee->id, 'institution_id' => $employee->institution_id, 'status' => 'Active', 'created_by' => $request->user()->id]);
        AuditLog::record('CREATE', $own, $employee->emp_no, "Installments of {$loan->loan_no} are taken from the salary of {$employee->full_name}");

        return redirect()->to(route('hr.staff.show', $employee).'#pay')->with('success', "Installments of {$loan->loan_no} are kept back from the salary as they fall due.");
    }

    public function salaryApprove(Request $request, PayrollSalary $salary)
    {
        if (app(Signings::class)->isOn('payroll')) {
            return back()->withErrors(['general' => 'Salaries are signed here for the whole month. The last signature approves them.']);
        }
        if ($salary->status !== 'Draft') {
            return back()->withErrors(['general' => 'Only draft salaries can be approved.']);
        }
        StaffRequests::ensureMayTouchPayOf($request->user(), $salary->employee);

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

        $own = 0;
        $count = DB::transaction(function () use ($month, $request, &$own): int {
            [$drafts, $mine] = PayrollSalary::where('payroll_month', $month)->where('status', 'Draft')->with('employee')->lockForUpdate()->get()
                ->partition(fn (PayrollSalary $salary) => StaffRequests::mayTouchPayOf($request->user(), $salary->employee));
            $own = $mine->count();
            $drafts->each(fn (PayrollSalary $salary) => app(Payroll::class)->approve($salary, $request->user()->id));

            return $drafts->count();
        });

        return redirect()->route('payroll.index', ['month' => $month])
            ->with($count ? 'success' : 'error', $count ? $count.' salaries approved and posted to accounting.'.($own ? ' Yours waits for somebody else.' : '') : ($own ? 'Only your own salary is left. Someone else has to approve it.' : 'There are no draft salaries for '.$month.'.'));
    }

    public function salaryPaid(Request $request, PayrollSalary $salary)
    {
        $data = $request->validate(['payment_mode' => ['nullable', 'in:Bank,Cash,Mobile Money']]);

        if ($salary->status !== 'Approved') {
            return back()->withErrors(['general' => 'Only approved salaries can be paid.']);
        }

        DB::transaction(fn () => app(Payroll::class)->pay($salary, $data['payment_mode'] ?? 'Bank', $request->user()->id));

        return redirect()->route('payroll.index', ['month' => $salary->payroll_month])
            ->with('success', 'Salary paid to '.$salary->employee->full_name.'.');
    }

    /** Mark every approved salary of the month as paid, for example once the bank has run the bank file. */
    public function payAll(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'payment_mode' => ['required', 'in:Bank,Cash,Mobile Money,Own']]);

        $left = 0;
        $paid = DB::transaction(function () use ($data, $request, &$left) {
            $approved = PayrollSalary::where('payroll_month', $data['month'])->where('status', 'Approved')->with('employee')->lockForUpdate()->get();
            if ($data['payment_mode'] === 'Own') {
                // Each the way written on the file; whoever has no account there is left for somebody to look at.
                [$approved, $without] = $approved->partition(fn (PayrollSalary $salary) => $salary->employee->canBePaidBy($salary->employee->pay_method));
                $left = $without->count();
            }

            return $approved->each(fn (PayrollSalary $salary) => app(Payroll::class)->pay($salary, $data['payment_mode'] === 'Own' ? str_replace('_', ' ', $salary->employee->pay_method) : $data['payment_mode'], $request->user()->id));
        });

        return redirect()->route('payroll.index', ['month' => $data['month']])
            ->with($paid->isEmpty() ? 'error' : 'success', $paid->isEmpty() ? 'There are no approved salaries waiting for '.$data['month'].'.' : $paid->count().' salaries paid, TZS '.number_format((float) $paid->sum('net_pay')).'.'.($left ? " {$left} not paid: no account or phone number is written for them." : ''));
    }

    public function salaryUnpay(Request $request, PayrollSalary $salary, Payroll $payroll): RedirectResponse
    {
        $payroll->unpay($salary, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $request->user()->id);

        return redirect()->route('payroll.index', ['month' => $salary->payroll_month])->with('success', "Payment taken back. The salary of {$salary->employee->full_name} is owed again.");
    }

    public function salaryReopen(Request $request, PayrollSalary $salary, Payroll $payroll): RedirectResponse
    {
        $payroll->reopen($salary, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $request->user()->id);

        return redirect()->route('payroll.index', ['month' => $salary->payroll_month])->with('success', "The salary of {$salary->employee->full_name} is a draft again.");
    }

    /** Tax, NSSF and WCF that nobody gave this employee. */
    public function addStatutory(Request $request, PayrollEmployee $employee, Payroll $payroll): RedirectResponse
    {
        $employee->addStatutoryPayheads($request->user()->id);
        $payroll->refreshDrafts(null, $employee->id);
        AuditLog::record('UPDATE', $employee, $employee->emp_no, "Tax and contributions are counted for {$employee->full_name}");

        return back()->with('success', "Tax and contributions are now counted for {$employee->full_name}.");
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

        return $request->query('view') === 'pdf' ? self::payslipPdf($salary, $request->string('lang')->toString()) : view('payroll.payslip', Payslips::data($salary, $request->string('lang')->toString()));
    }

    /** Once more to one person, or to everybody paid this month whom it has not reached. */
    public function sendSlips(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'salary_id' => ['nullable', 'integer']]);
        $rules = PayRules::settings(Tenant::require());
        if (! $rules['slip_email'] && ! $rules['slip_sms']) {
            return back()->withErrors(['general' => 'Sending payslips is switched off. Switch it on under HR, Setup.']);
        }
        $salaries = PayrollSalary::with('employee')->where('payroll_month', $data['month'])->where('status', 'Paid')->whereNull('slip_due_at')
            ->when($data['salary_id'] ?? null, fn ($query, $id) => $query->whereKey($id), fn ($query) => $query->whereNull('slip_sent_at'))->get()
            ->filter(fn (PayrollSalary $salary) => ($rules['slip_email'] && filled($salary->employee->email)) || ($rules['slip_sms'] && MoneyPlaces::phone($salary->employee->phone) !== null));
        $salaries->each(fn (PayrollSalary $salary) => $salary->update(['slip_due_at' => now(), 'slip_sent_at' => null, 'slip_way' => null]));

        return redirect()->route('payroll.index', ['month' => $data['month'], 'step' => 'pay'])
            ->with($salaries->isEmpty() ? 'error' : 'success', $salaries->isEmpty() ? 'Nobody to send to: every payslip is sent, or there is no address on the staff file. Print those.' : $salaries->count().' '.str('payslip')->plural($salaries->count()).' will leave within a few minutes.');
    }

    /** All payslips of a month in one file, or only those of people it does not reach any other way. */
    public function slips(Request $request): Response|RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'only' => ['nullable', 'in:paper'], 'lang' => ['nullable', 'in:en,sw']]);
        $salaries = PayrollSalary::with(['employee.user', 'breakdowns.payhead', 'run'])->where('payroll_month', $data['month'])->whereIn('status', ['Approved', 'Paid'])->get()
            ->when(isset($data['only']), fn (Collection $all) => $all->filter(Payslips::onPaper(...)))->sortBy(fn (PayrollSalary $salary) => $salary->employee->full_name)->values();
        if ($salaries->isEmpty()) {
            return back()->withErrors(['general' => 'There is no payslip to print.']);
        }
        abort_if($salaries->count() > 200, 422, 'At most 200 payslips fit in one file.');

        return PdfPaper::answer(Payslips::together($salaries, $data['lang'] ?? null), 'Payslips_'.$data['month'].'.pdf');
    }

    public static function payslipPdf(PayrollSalary $salary, ?string $language = null): Response
    {
        return PdfPaper::answer(Payslips::pdf($salary, $language), Payslips::name($salary));
    }
}
