<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Complaint;
use App\Models\ComplianceDuty;
use App\Models\CreditScore;
use App\Models\CrmTask;
use App\Models\FixedDeposit;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Insurance\Claim;
use App\Models\Insurance\Policy;
use App\Models\InsuranceClaim;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\Lead;
use App\Models\Letter;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\OfficeFile;
use App\Models\OfficePaper;
use App\Models\OnlineMeeting;
use App\Models\OnlineMeetingTask;
use App\Models\PayrollEmployee;
use App\Models\PayrollLeave;
use App\Models\PayrollRun;
use App\Models\PayrollSalary;
use App\Models\SavedReport;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\StrLog;
use App\Models\Subscription;
use App\Models\SupplierBill;
use App\Models\User;
use App\Models\VicobaLoan;
use App\Models\VicobaLoanRequest;
use App\Models\VicobaMember;
use App\Support\AppRegistry;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * What every app says about itself in a few figures, on its own overview.
 * A figure names the page behind it, and is shown only to those who may open that page.
 */
class Overviews
{
    private const OPEN_LOANS = ['Disbursed', 'Active'];

    private ?Collection $book = null;

    /** @return list<array{icon: string, label: string, value: string, hint: string, href: string}> */
    public function figures(string $app, User $user): array
    {
        $figures = match ($app) {
            'mfi' => $this->lending(), 'savings' => $this->savings(), 'accounting' => $this->accounting(), 'insurance' => $this->loanInsurance(), 'vicoba' => $this->vicoba(), 'hr' => $this->staff(), 'payroll' => $this->payroll(),
            'compliance' => $this->compliance(), 'credit' => $this->credit(), 'reports' => $this->reports(), 'outreach' => $this->crm(), 'admin' => $this->admin(), 'meetings' => $this->meetings(), 'files' => $this->files(), 'saas' => $this->platform(), 'insurer' => $this->insurer(), default => [],
        };

        return collect($figures)->filter(fn (array $figure) => AppRegistry::mayOpen(['route' => $figure[4]], $user))
            ->map(fn (array $figure) => ['icon' => $figure[0], 'label' => $figure[1], 'value' => (string) $figure[2], 'hint' => $figure[3], 'href' => route($figure[4], $figure[5] ?? [])])->values()->all();
    }

    /**
     * The rest of an overview page.
     *
     * @return array{charts: list<array<string, mixed>>, counts: array{string, list<array{string, string|int, ?string}>}, table: ?array{title: string, href: ?string, heads: list<string>, rows: list<list<string>>}, start: list<array{string, string, 2?: string}>}
     */
    public function details(string $app): array
    {
        return match ($app) {
            'accounting' => $this->accountingDetails(), 'payroll' => $this->payrollDetails(), 'compliance' => $this->complianceDetails(), 'credit' => $this->creditDetails(), 'reports' => $this->reportsDetails(), 'admin' => $this->adminDetails(),
        };
    }

    /** @return array{lent: Collection<string, float>, collected: Collection<string, float>} */
    public function lendingMonths(): array
    {
        return [
            'lent' => $this->monthly(Loan::query(), 'disbursement_date', 'disbursed_amount'),
            'collected' => $this->monthly(LoanRepayment::whereNull('reversed_at')->whereDate('payment_date', '<=', today()), 'payment_date', 'amount'),
        ];
    }

    /** @return array{income: Collection<string, float>, expenses: Collection<string, float>} */
    public function resultMonths(): array
    {
        return [
            'income' => $this->monthly($this->lines('Income'), 'journal_entries.entry_date', 'journal_entry_lines.credit - journal_entry_lines.debit'),
            'expenses' => $this->monthly($this->lines('Expense'), 'journal_entries.entry_date', 'journal_entry_lines.debit - journal_entry_lines.credit'),
        ];
    }

    private function lending(): array
    {
        $book = $this->book();
        $month = $this->lendingMonths();

        return [
            ['ph-briefcase', 'Portfolio', Money::short($book->sum('principal')), number_format($book->count()).' running loans', 'loans.active'],
            ['ph-money-wavy', 'Collected', Money::short($month['collected']->last()), 'This month', 'loans.repayments'],
            ['ph-hand-deposit', 'Disbursed', Money::short($month['lent']->last()), 'This month', 'loans.disbursements'],
            ['ph-tray', 'Applications', number_format(Loan::whereIn('status', ['Pending', 'Approved_Level1'])->count()), 'Waiting for a decision', 'loans.applications'],
        ];
    }

    private function savings(): array
    {
        $active = SavingsAccount::where('status', 'Active');

        return [
            ['ph-piggy-bank', 'Savings', Money::short((clone $active)->sum('balance')), number_format((clone $active)->count()).' active accounts', 'savings.index'],
            ['ph-lock-simple', 'Fixed deposits', Money::short(FixedDeposit::whereIn('status', ['Active', 'Matured'])->sum('principal_amount')), 'Held now', 'savings.fixed_deposits'],
            ['ph-arrow-down-left', 'Paid in', Money::short(SavingsTransaction::where('type', 'Deposit')->whereNull('reversed_at')->where('created_at', '>=', now()->startOfMonth())->sum('amount')), 'This month', 'savings.dashboard'],
        ];
    }

    private function accounting(): array
    {
        $result = $this->resultMonths();
        $cash = (float) $this->lines('Asset')->whereIn('coas.id', app(MoneyAccounts::class)->coaIds(Tenant::currentId()))->sum(DB::raw('journal_entry_lines.debit - journal_entry_lines.credit'));
        $bills = SupplierBill::whereNull('reversed_at')->whereColumn('paid', '<', 'amount');

        return [
            ['ph-wallet', 'Cash and bank', Money::short($cash), 'In the books today', 'accounting.ledger'],
            ['ph-chart-line-up', 'Income', Money::short($result['income']->last()), 'This month', 'accounting.income_statement'],
            ['ph-receipt', 'Expenses', Money::short($result['expenses']->last()), 'This month', 'accounting.expenses'],
            ['ph-file-text', 'Bills to pay', Money::short((clone $bills)->sum(DB::raw('amount - paid'))), number_format((clone $bills)->count()).' open bills', 'accounting.bills'],
        ];
    }

    private function loanInsurance(): array
    {
        $open = Loan::whereIn('status', self::OPEN_LOANS);
        $covered = (clone $open)->where('insurance_fee', '>', 0);

        return [
            ['ph-shield-check', 'Insured loans', number_format((clone $covered)->count()), 'Of '.number_format($open->count()).' running loans', 'insurance.loans'],
            ['ph-umbrella', 'Under cover', Money::short($covered->sum('disbursed_amount')), 'Amount lent', 'insurance.index'],
            ['ph-first-aid-kit', 'Claims', number_format(InsuranceClaim::whereIn('status', ['Submitted', 'Approved'])->count()), 'Not settled yet', 'insurance.claims'],
        ];
    }

    private function vicoba(): array
    {
        $groups = Group::where('is_vicoba', true)->get();
        $members = VicobaMember::whereIn('group_id', $groups->modelKeys());
        $open = VicobaLoan::where('status', 'Open')->whereIn('group_id', $groups->modelKeys());

        return [
            ['ph-users-three', 'VICOBA members', number_format((clone $members)->where('is_active', true)->count()), number_format($groups->count()).($groups->count() === 1 ? ' group' : ' groups'), 'vicoba.members'],
            ['ph-coins', 'Shares', Money::short((clone $members)->sum('share_capital')), 'Held by members', 'vicoba.shares'],
            ['ph-hand-coins', 'Loans in groups', Money::short((clone $open)->sum('balance')), number_format($open->count()).' open loans', 'vicoba.loans'],
            ['ph-hourglass-medium', 'Loan requests', number_format(VicobaLoanRequest::where('status', 'Waiting')->count()), 'Waiting for the group', 'vicoba.loans', ['show' => 'requests']],
        ];
    }

    private function staff(): array
    {
        $today = today()->toDateString();

        return [
            ['ph-users-three', 'Staff', number_format(PayrollEmployee::where('status', 'Active')->count()), 'At work', 'hr.staff.index'],
            ['ph-calendar-minus', 'On leave', number_format(PayrollLeave::where('status', 'Approved')->whereDate('leave_from', '<=', $today)->whereDate('leave_to', '>=', $today)->count()), 'Today', 'hr.leaves'],
            ['ph-hourglass-medium', 'Leave requests', number_format(PayrollLeave::where('status', 'Pending')->count()), 'Waiting for an answer', 'hr.leaves', ['status' => 'Pending']],
        ];
    }

    private function payroll(): array
    {
        $last = PayrollRun::orderByDesc('payroll_month')->latest('id')->first();
        $about = $last ? $last->payroll_month : 'No payroll yet';

        return [
            ['ph-money', 'Last payroll', Money::short($last?->total_net), 'To staff, '.$about, 'payroll.index'],
            ['ph-stack', 'Before deductions', Money::short($last?->total_gross), $about, 'payroll.index'],
            ['ph-users-three', 'On payroll', number_format(PayrollEmployee::where('status', 'Active')->count()), 'Active staff', 'payroll.index'],
            ['ph-hourglass-medium', 'To approve', number_format(PayrollSalary::where('status', 'Draft')->count()), 'Salaries not approved', 'payroll.index'],
        ];
    }

    private function compliance(): array
    {
        $isInsurer = (bool) Tenant::institution()?->isInsurer();
        $open = Complaint::whereNotIn('status', ['Resolved', 'Closed']);

        return array_merge([
            ['ph-chats', 'Open complaints', number_format((clone $open)->count()), 'Not answered yet', 'compliance.complaints'],
        ], $isInsurer ? [
            ['ph-calendar-check', 'Received', number_format(Complaint::where('received_at', '>=', now()->startOfMonth())->count()), 'Complaints this month', 'compliance.complaints'],
            ['ph-clock-countdown', 'Past the time', number_format((clone $open)->where('answer_by', '<', now())->count()), 'Complaints without an answer', 'compliance.complaints'],
            ['ph-graduation-cap', 'Duties', number_format(ComplianceDuty::where('next_on', '<=', today()->addDays(30))->count()), 'Due within 30 days', 'compliance.duties'],
        ] : [
            ['ph-warning', 'Bad loans', number_format($this->book()->where('days', '>', 90)->count()), 'More than 90 days late', 'compliance.classification'],
            ['ph-money-wavy', 'To tell the FIU', number_format(app(FiuReports::class)->waitingCount() + StrLog::where('status', '!=', 'Filed')->count()), 'Large money and suspicions', 'compliance.fiu'],
            ['ph-identification-card', 'Without an ID', number_format(Client::where(fn ($any) => $any->whereNull('id_number')->orWhere('id_number', ''))->count()), 'Clients to complete', 'compliance.index'],
        ]);
    }

    private function credit(): array
    {
        $late = $this->book()->where('days', '>', 0);

        return [
            ['ph-bell', 'On the watchlist', number_format($late->count()), 'Loans that are late', 'credit.monitor'],
            ['ph-warning', 'At risk', Money::short($late->sum('principal')), 'Principal of late loans', 'credit.monitor'],
            ['ph-gauge', 'Average score', number_format((float) CreditScore::whereIn('id', CreditScore::selectRaw('max(id)')->groupBy('client_id'))->avg('score')), 'Latest of each client', 'credit.index'],
            ['ph-user-check', 'Assessed', number_format(CreditScore::distinct()->count('client_id')), 'Clients with a score', 'credit.index'],
        ];
    }

    private function reports(): array
    {
        $book = $this->book();
        $total = $book->sum('principal');
        $risk = fn (int $days): string => ($total > 0 ? round($book->where('days', '>', $days)->sum('principal') / $total * 100, 1) : 0).'%';

        return [
            ['ph-briefcase', 'Portfolio', Money::short($total), number_format($book->count()).' running loans', 'reports.portfolio'],
            ['ph-chart-pie-slice', 'At risk', $risk(0), 'One day late or more', 'reports.par'],
            ['ph-hourglass-medium', 'PAR 30', $risk(30), 'More than 30 days late', 'reports.par_aging'],
            ['ph-table', 'Own reports', number_format(SavedReport::where(fn ($any) => $any->where('for_all', true)->orWhere('created_by', Auth::id()))->count()), 'Made here', 'reports.own'],
        ];
    }

    private function crm(): array
    {
        return [
            ['ph-user-focus', 'Open leads', number_format(Lead::whereNotIn('status', ['Applied', 'Lost'])->count()), 'Not decided yet', 'crm.board'],
            ['ph-check-square', 'Tasks', number_format(CrmTask::whereNull('done_at')->whereDate('due_on', '<=', today())->count()), 'Due today or late', 'crm.tasks'],
            ['ph-signature', 'Letters', number_format(Letter::where('status', Letter::WAITING)->visibleTo(Auth::user())->count()), 'Waiting for a signature', 'letters.index', ['folder' => 'waiting']],
        ];
    }

    private function meetings(): array
    {
        $mine = fn () => OnlineMeeting::of(Auth::user());

        return [
            ['ph-video-camera', 'Running now', number_format($mine()->where('status', 'Live')->count()), 'You can join', 'meet.index'],
            ['ph-calendar-dots', 'Coming', number_format($mine()->where('status', 'Planned')->where('starts_at', '>=', now())->count()), 'You are asked to', 'meet.index'],
            ['ph-check-square', 'Follow-ups', number_format(OnlineMeetingTask::whereNull('done_at')->where('user_id', Auth::id())->count()), 'You promised', 'meet.tasks'],
            ['ph-notebook', 'Records', number_format(OnlineMeeting::query()->readBy(Auth::user())->where('status', 'Ended')->count()), 'Meetings that were held', 'meet.records'],
        ];
    }

    private function files(): array
    {
        $files = fn () => OfficeFile::query()->openTo(Auth::user());

        return [
            ['ph-files', 'Files', number_format($files()->count()), 'In the cabinets you open', 'files.all'],
            ['ph-calendar-x', 'End soon', number_format($files()->ending()->count()), 'Contracts and licences', 'files.contracts', ['show' => 'soon']],
            ['ph-envelope-simple-open', 'To answer', number_format($files()->unanswered()->count()), 'Letters received', 'files.letters'],
            ['ph-signature', 'To sign', number_format(OfficePaper::query()->waitingFor(Auth::user())->count()), 'Papers and requests', 'files.requests', ['show' => 'sign']],
        ];
    }

    private function admin(): array
    {
        return [
            ['ph-users-three', 'Users', number_format($this->users()->where('is_active', true)->count()), 'Can sign in', 'users.index'],
            ['ph-buildings', 'Branches', number_format(Branch::count()), 'Of the institution', 'admin.branches'],
            ['ph-check-square-offset', 'Approvals', number_format(ApprovalRequest::where('status', ApprovalRequest::WAITING)->count()), 'Waiting for a second person', 'approvals.index'],
            ['ph-clipboard-text', 'Changes', number_format(AuditLog::where('created_at', '>=', today())->count()), 'Written down today', 'admin.audit'],
        ];
    }

    private function platform(): array
    {
        return [
            ['ph-bank', 'Institutions', number_format(Institution::where('is_active', true)->count()), 'Active', 'saas.institutions'],
            ['ph-repeat', 'Every month', Money::short(Subscription::withoutGlobalScopes()->where('status', 'Active')->sum('price_per_month')), 'From active plans', 'saas.dashboard'],
            ['ph-receipt', 'Not paid', Money::short(BillingInvoice::withoutGlobalScopes()->whereIn('status', ['Pending', 'Overdue'])->sum('amount')), 'Invoices', 'saas.payments'],
        ];
    }

    private function insurer(): array
    {
        return [
            ['ph-shield-check', 'Policies', number_format(Policy::inForce()->count()), 'In force', 'ins.policies.index'],
            ['ph-umbrella', 'Sum insured', Money::short(Policy::inForce()->sum('sum_insured')), 'In force', 'ins.index'],
            ['ph-first-aid-kit', 'Claims', number_format(Claim::open()->count()), 'Open', 'ins.claims.index'],
            ['ph-file-text', 'Quotations', number_format(Policy::whereIn('status', ['Quotation', 'Approved'])->count()), 'Not policies yet', 'ins.quotes'],
        ];
    }

    private function accountingDetails(): array
    {
        $result = $this->resultMonths();

        return [
            'charts' => [$this->chart('Income', $result['income']), $this->chart('Expenses', $result['expenses'], '#F69872')],
            'counts' => ['Journal', [
                ['Drafts to post', JournalEntry::where('status', 'Draft')->count(), route('accounting.journals', ['status' => 'Draft'])],
                ['Posted this month', JournalEntry::where('status', 'Posted')->whereDate('entry_date', '>=', now()->startOfMonth())->whereDate('entry_date', '<=', today())->count(), route('accounting.journals')],
                ['Bills past their day', SupplierBill::whereNull('reversed_at')->whereColumn('paid', '<', 'amount')->whereDate('due_date', '<', today())->count(), route('accounting.bills')],
            ]],
            'table' => ['title' => 'Latest entries', 'href' => route('accounting.journals'), 'heads' => ['No.', 'Day', 'About', 'Status', '>Amount'],
                'rows' => JournalEntry::withSum('lines', 'debit')->latest('entry_date')->latest('id')->limit(6)->get()->map(fn (JournalEntry $entry) => [$entry->journal_no, $entry->entry_date->format('d M Y'), str($entry->description)->limit(60)->toString(), $entry->status, number_format((float) $entry->lines_sum_debit)])->all()],
            'start' => [['Record an expense', route('accounting.expenses')], ['Write a journal entry', route('accounting.journals')], ['Reconcile the bank', route('accounting.reconciliation.index')], ['Balance sheet', route('accounting.balance_sheet')]],
        ];
    }

    private function payrollDetails(): array
    {
        $runs = PayrollRun::orderByDesc('payroll_month')->limit(6)->get();
        $byMonth = $runs->groupBy('payroll_month')->sortKeys();

        return [
            'charts' => [
                $this->chart('Net pay', $byMonth->map(fn (Collection $month) => (float) $month->sum('total_net')), '#6E72A8', 'Latest payrolls'),
                $this->chart('Deductions', $byMonth->map(fn (Collection $month) => (float) $month->sum('total_deductions')), '#F69872', 'Latest payrolls'),
            ],
            'counts' => ['Salaries', PayrollSalary::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($total, $status) => [str_replace('_', ' ', (string) $status), (int) $total, route('payroll.index')])->values()->all()],
            'table' => ['title' => 'Payrolls', 'href' => route('payroll.reports'), 'heads' => ['No.', 'Month', 'Staff', '>Before deductions', '>Net'],
                'rows' => $runs->map(fn (PayrollRun $run) => [$run->run_no, $run->payroll_month, (string) $run->total_employees, number_format((float) $run->total_gross), number_format((float) $run->total_net)])->all()],
            'start' => [['Run payroll', route('payroll.index')], ['Payheads', route('payroll.payheads')], ['Statutory returns', route('payroll.statutory')], ['Payroll reports', route('payroll.reports')]],
        ];
    }

    private function complianceDetails(): array
    {
        $isInsurer = (bool) Tenant::institution()?->isInsurer();
        $months = $this->monthly(Complaint::query(), 'received_at', '1');
        $classes = [['On time', 0, 0], ['1-30', 1, 30], ['31-90', 31, 90], ['Over 90', 91, PHP_INT_MAX]];
        $byClass = collect($classes)->mapWithKeys(fn (array $class) => [$class[0] => $isInsurer ? 0.0 : (float) $this->book()->whereBetween('days', [$class[1], $class[2]])->sum('principal')]);

        return [
            'charts' => array_values(array_filter([
                $this->chart('Complaints', $months, '#F69872', 'Received in the last 6 months', false),
                $isInsurer ? null : $this->chart('Loans by days late', $byClass, '#6E72A8', 'Principal today'),
            ])),
            'counts' => ['Complaints', Complaint::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($total, $status) => [str_replace('_', ' ', (string) $status), (int) $total, route('compliance.complaints')])->values()->all()],
            'table' => ['title' => 'Latest complaints', 'href' => route('compliance.complaints'), 'heads' => ['Received', 'Who', 'About', 'Status'],
                'rows' => Complaint::with('client')->latest('received_at')->latest('id')->limit(6)->get()->map(fn (Complaint $one) => [(string) $one->received_at?->format('d M Y'), $one->client ?? (string) $one->complainant_name, str_replace('_', ' ', (string) $one->category), str_replace('_', ' ', (string) $one->status)])->all()],
            'start' => array_merge([['Record a complaint', route('compliance.complaints')]], $isInsurer ? [] : [['Returns to the regulator', route('compliance.bot.index')], ['Large cash', route('compliance.ctr')], ['Credit bureau file', route('compliance.crb')]]),
        ];
    }

    private function creditDetails(): array
    {
        $late = $this->book()->where('days', '>', 0);
        $scores = CreditScore::whereIn('id', CreditScore::selectRaw('max(id)')->groupBy('client_id'))->toBase()->selectRaw('rating, count(*) as total')->groupBy('rating')->pluck('total', 'rating');
        $classes = ['1 to 7' => [1, 7], '8 to 30' => [8, 30], '31 to 90' => [31, 90], 'Over 90' => [91, PHP_INT_MAX]];

        return [
            'charts' => [
                $this->chart('Late principal', collect($classes)->map(fn (array $days) => (float) $late->whereBetween('days', $days)->sum('principal')), '#F69872', 'By days late, today'),
                $this->chart('Clients by rating', $scores->map(fn ($total) => (float) $total), '#6E72A8', 'Latest score of each client', false),
            ],
            'counts' => ['Late loans', collect($classes)->map(fn (array $days, string $name) => [$name.' days', $late->whereBetween('days', $days)->count(), route('credit.monitor')])->values()->all()],
            'table' => ['title' => 'Look at these first', 'href' => route('credit.monitor'), 'heads' => ['Loan', 'Client', '>Days late', '>Principal'],
                'rows' => $late->sortByDesc('days')->take(6)->map(fn (array $row) => [$row['loan']->loan_no, $row['loan']->client, (string) $row['days'], number_format($row['principal'])])->values()->all()],
            'start' => [['Assess a client', route('credit.index')], ['Watchlist', route('credit.monitor')]],
        ];
    }

    private function reportsDetails(): array
    {
        $months = $this->lendingMonths();

        return [
            'charts' => [$this->chart('Money lent', $months['lent']), $this->chart('Money collected', $months['collected'], '#F69872', type: 'line')],
            'counts' => ['Loans by status', Loan::toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($total, $status) => [str_replace('_', ' ', (string) $status), (int) $total, null])->values()->all()],
            'table' => ['title' => 'Portfolio by product', 'href' => route('reports.loan_product_performance'), 'heads' => ['Product', '>Loans', '>Principal', '>Late'],
                'rows' => $this->book()->groupBy(fn (array $row) => $row['loan']->product?->name ?? 'No product')->map(fn (Collection $rows, string $name) => [$name, number_format($rows->count()), number_format($rows->sum('principal')), number_format($rows->where('days', '>', 0)->sum('principal'))])->values()->all()],
            'start' => [['Build a report', route('reports.own')], ['PAR aging', route('reports.par_aging')], ['Collections', route('reports.collections')], ['Portfolio trend', route('reports.portfolio_trend')]],
        ];
    }

    private function adminDetails(): array
    {
        $days = collect(range(6, 0))->mapWithKeys(fn (int $back) => [today()->subDays($back)->toDateString() => 0.0]);
        $changes = $days->merge(AuditLog::where('created_at', '>=', today()->subDays(6))->toBase()->selectRaw('date(created_at) as day, count(*) as total')->groupBy('day')->pluck('total', 'day')->map(fn ($total) => (float) $total));
        $roles = $this->users()->where('is_active', true)->with('roles')->get()->countBy(fn (User $user) => $user->roles->first()?->name ?? $user->account_type ?? 'No role');

        return [
            'charts' => [
                $this->chart('Changes', $changes->mapWithKeys(fn (float $total, string $day) => [date('D', strtotime($day)) => $total]), '#6E72A8', 'Last 7 days', false),
                $this->chart('Users by role', $roles->map(fn (int $total) => (float) $total), '#8FC1E3', 'Who can sign in', false),
            ],
            'counts' => ['Users', [
                ['Can sign in', $this->users()->where('is_active', true)->count(), route('users.index')],
                ['Closed', $this->users()->where('is_active', false)->count(), route('users.index')],
                ['Never signed in', $this->users()->where('is_active', true)->whereNull('last_login_at')->count(), route('users.index')],
            ]],
            'table' => ['title' => 'Latest changes', 'href' => route('admin.audit'), 'heads' => ['When', 'Who', 'What'],
                'rows' => Auth::user()->can('audit.view') ? AuditLog::with('user')->latest('id')->limit(6)->get()->map(fn (AuditLog $log) => [$log->created_at->format('d M H:i'), $log->user ?? (string) $log->username, str($log->summary)->limit(80)->toString()])->all() : []],
            'start' => [['Add a user', route('users.index'), 'users.manage'], ['Roles', route('users.roles'), 'users.manage'], ['Branches', route('admin.branches'), 'branches.manage'], ['Settings', route('settings.index'), 'settings.manage']],
        ];
    }

    /** @param  Collection<string, float>  $values */
    private function chart(string $title, Collection $values, string $color = '#6E72A8', string $caption = 'Last 6 months', bool $money = true, string $type = 'bar'): array
    {
        $labels = $values->keys()->map(fn (string|int $key) => preg_match('/^\d{4}-\d{2}$/', (string) $key) ? date('M', strtotime($key.'-01')) : (string) $key);

        return ['title' => $title, 'total' => $money ? Money::short($values->sum()) : number_format($values->sum()), 'caption' => $caption, 'type' => $type, 'labels' => $labels, 'values' => $values->values(), 'color' => $color, 'money' => $money];
    }

    /** @return Collection<string, float> Six months, the present one last; a quiet month is zero. */
    private function monthly(Builder $query, string $day, string $amount): Collection
    {
        $start = now()->startOfMonth();
        $months = collect(range(5, 0))->mapWithKeys(fn (int $ago) => [$start->copy()->subMonths($ago)->format('Y-m') => 0.0]);
        $month = DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', {$day})" : "DATE_FORMAT({$day}, '%Y-%m')";

        return $months->merge($query->toBase()->selectRaw("{$month} as month, SUM({$amount}) as total")->where($day, '>=', $start->copy()->subMonths(5))->groupByRaw($month)->pluck('total', 'month')
            ->only($months->keys())->map(fn ($total) => (float) $total));
    }

    /** Posted lines of one type of account up to today, without what only closes a year. */
    private function lines(string $type): Builder
    {
        return JournalEntryLine::query()->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')->join('coas', 'coas.id', '=', 'journal_entry_lines.coa_id')
            ->when(Tenant::currentId(), fn (Builder $query, int $id) => $query->where('journal_entries.institution_id', $id))
            ->where('journal_entries.status', 'Posted')->whereDate('journal_entries.entry_date', '<=', today())->where('coas.type', $type)
            ->when($type !== 'Asset', fn (Builder $query) => $query->whereNotIn(DB::raw("coalesce(journal_entries.reference_type, '')"), YearEnd::TYPES));
    }

    private function users(): Builder
    {
        return User::query()->when(Tenant::currentId(), fn (Builder $query, int $id) => $query->where('institution_id', $id));
    }

    private function book(): Collection
    {
        return $this->book ??= app(LoanBook::class)->at(today(), ['client', 'product']);
    }
}
