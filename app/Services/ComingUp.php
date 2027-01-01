<?php

namespace App\Services;

use App\Models\AuditFinding;
use App\Models\BillingInvoice;
use App\Models\Client;
use App\Models\ClientCheck;
use App\Models\CollateralShortfall;
use App\Models\CollectionCase;
use App\Models\CreditLine;
use App\Models\Document;
use App\Models\FixedDeposit;
use App\Models\IncomeTaxYear;
use App\Models\Institution;
use App\Models\Insurance\Instalment;
use App\Models\Insurance\Intermediary;
use App\Models\Insurance\Policy;
use App\Models\Insurance\Treaty;
use App\Models\InterestTax;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanCheque;
use App\Models\OnlineMeetingTask;
use App\Models\PayrollEmployee;
use App\Models\PayrollSalary;
use App\Models\RecurringDeposit;
use App\Models\RecurringEntry;
use App\Models\RepaymentSchedule;
use App\Models\StatutoryPayment;
use App\Models\Subscription;
use App\Models\SupplierBill;
use App\Models\TaxPayment;
use App\Models\User;
use App\Models\VicobaLoan;
use App\Models\WithheldTax;
use App\Support\PayRules;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Everything that has a day: bills to pay, taxes to hand over, deposits that end, papers that expire. Each is said some days
 * before, stays while it is late, and goes by itself once it is done, for it is read from the records every time.
 *
 * @phpstan-type Entry array{url: string, on: ?CarbonInterface, what: string, amount?: float|null}
 * @phpstan-type Row array{title: string, body: string, icon: string, url: string, loans: list<string>, late: bool, rings: bool}
 */
class ComingUp
{
    /** How many days before it is said: what is paid, and what takes longer to arrange. */
    public const SOON = 7;

    public const MONTH = 30;

    private const FEW = 3;

    /** On these days before or after its day, a job also rings in the morning. */
    private const RING = [30, 14, 7, 3, 1, 0, -1, -7, -30];

    /** Contributions of months longer ago than this were settled in another way. */
    private const MONTHS_BACK = 6;

    public function __construct(private readonly TaxesOwed $taxes, private readonly StatutoryReturns $returns) {}

    /** @return list<Row> What is late first. */
    public function for(User $user): array
    {
        // An auditor looks on; the work belongs to others.
        if ($user->isAuditor()) {
            return [];
        }
        $institution = Tenant::institution();
        if (! $institution) {
            return $user->isSuperAdmin() ? $this->sorted($this->ofPlatform()) : [];
        }

        return $this->sorted([
            ...$this->ofBooks($user, $institution),
            ...$this->ofStaff($user, $institution),
            ...$this->ofOffice($user, $institution),
            ...($institution->isInsurer() ? $this->ofInsurer($user) : [...$this->ofLoans($user), ...$this->ofSavings($user)]),
        ]);
    }

    /** @param  list<?array<string, mixed>>  $rows  @return list<Row> */
    private function sorted(array $rows): array
    {
        return collect($rows)->filter()->sortByDesc('late')->values()->all();
    }

    /** @return list<?array<string, mixed>> */
    private function ofBooks(User $user, Institution $institution): array
    {
        if (! $user->can('accounting.manage') || ! $institution->appInstalled('accounting')) {
            return [];
        }
        $bills = SupplierBill::unpaid()->whereDate('due_date', '<=', $this->by(self::SOON))->get()
            ->map(fn (SupplierBill $bill) => $this->entry($this->path('accounting.bills.show', $bill), $bill->due_date, $bill->supplier, $bill->left()));
        $repeating = RecurringEntry::where('is_active', true)->get();
        $next = $repeating->whereNull('problem')->where('kind', RecurringEntry::BILL)->filter(fn (RecurringEntry $entry) => $entry->nextOn()?->between(today(), today()->addDays(self::SOON)))
            ->map(fn (RecurringEntry $entry) => $this->entry($this->path('accounting.repeating').'#'.$entry->id, $entry->nextOn(), $entry->name, $entry->amount()));
        $stuck = $repeating->whereNotNull('problem')->map(fn (RecurringEntry $entry) => $this->entry($this->path('accounting.repeating').'#problem-'.$entry->id, null, $entry->name.': '.$entry->problem));
        $drafts = JournalEntry::where('status', 'Draft')->pluck('id')->map(fn (int $id) => $this->entry($this->path('accounting.journals', ['status' => 'Draft']).'#'.$id, null, 'They are not in the books yet'));

        return [
            $this->row($bills, 'bill', 'to pay', 'ph-invoice', $this->path('accounting.bills')),
            $this->row($this->taxesDue($institution), 'tax', 'to hand over', 'ph-bank', $this->path('accounting.taxes')),
            $this->row($next, 'repeating bill', 'on the way', 'ph-repeat', $this->path('accounting.repeating')),
            $this->row($stuck, 'repeating entry', 'could not be written', 'ph-warning', $this->path('accounting.repeating')),
            $this->row($drafts, 'journal', 'to post', 'ph-notebook', $this->path('accounting.journals', ['status' => 'Draft'])),
        ];
    }

    /** @return Collection<int, Entry> */
    private function taxesDue(Institution $institution): Collection
    {
        $rows = $this->kept('taxes', [JournalEntry::class, WithheldTax::class, TaxPayment::class, InterestTax::class, IncomeTaxYear::class], fn () => $this->taxes->of($institution)
            ->map(fn (array $row) => ['url' => ($row['url'] ? Str::after($row['url'], url('/')) : $this->path('accounting.taxes')).'#'.Str::slug($row['name'].' '.$row['period']), 'on' => $row['due']->toDateString(), 'what' => $row['name'].', '.$row['period'], 'amount' => $row['owed']])->all());

        return $this->due($rows);
    }

    /** @return list<?array<string, mixed>> */
    private function ofStaff(User $user, Institution $institution): array
    {
        $rows = [];
        if ($user->can('payroll.manage') && $institution->appInstalled('payroll')) {
            $rows[] = $this->row($this->contributionsDue($institution), 'contribution', 'to hand over', 'ph-hand-coins');
            $rows[] = $this->salariesNotPrepared();
        }
        if ($user->can('hr.manage') && $institution->appInstalled('hr')) {
            $ends = PayrollEmployee::where('status', 'Active')->whereNull('exit_date')
                ->where(fn ($any) => $any->whereDate('contract_ends_on', '<=', $this->by(self::MONTH))->orWhereDate('probation_ends_on', '<=', $this->by(self::MONTH)))->get()
                ->flatMap(fn (PayrollEmployee $employee) => collect(['contract' => $employee->contract_ends_on, 'probation' => $employee->probation_ends_on])
                    // A probation long over was decided; a contract that ran out is not.
                    ->filter(fn (?CarbonInterface $on, string $what) => $on && $on <= today()->addDays(self::MONTH) && ($what === 'contract' || $on >= today()->subDays(self::SOON)))
                    ->map(fn (CarbonInterface $on, string $what) => $this->entry($this->path('hr.staff.show', $employee), $on, ucfirst($what)." of {$employee->full_name}"))->values());
            // StaffEndings rings on its own days (routes/console.php).
            $rows[] = $this->row($ends, 'contract or probation', 'ending', 'ph-calendar-x', $this->path('hr.staff.index'), 'contracts or probations', rings: false);
        }

        return $rows;
    }

    /** What was kept back from salaries and has to reach TRA and the funds. @return Collection<int, Entry> */
    private function contributionsDue(Institution $institution): Collection
    {
        $rows = $this->kept('contributions', [PayrollSalary::class, StatutoryPayment::class], function () use ($institution): array {
            $heslb = PayRules::settings($institution->id)['heslb_day'];

            return collect(range(self::MONTHS_BACK, 0))->map(fn (int $back) => today()->startOfMonth()->subMonths($back)->format('Y-m'))->flatMap(function (string $month) use ($heslb): array {
                $due = $this->returns->due($month);

                return collect(StatutoryReturns::BODIES)->map(fn (array $body, string $key) => [
                    'url' => $this->path('payroll.statutory', ['month' => $month]).'#'.$key, 'on' => PayRules::dueOn($key, $month, $heslb)->toDateString(),
                    'what' => $body[0].', '.CarbonImmutable::parse($month.'-01')->format('F'), 'amount' => round(array_sum(array_intersect_key($due, array_flip($body[1]))), 2),
                ])->where('amount', '>', 0)->values()->all();
            })->all();
        });

        return $this->due($rows);
    }

    /** @return array<string, mixed>|null */
    private function salariesNotPrepared(): ?array
    {
        $month = now()->format('Y-m');
        if (now()->day < 25 || PayrollSalary::where('payroll_month', $month)->exists() || ! $people = PayrollEmployee::where('status', 'Active')->count()) {
            return null;
        }
        $url = $this->path('payroll.index', ['month' => $month]);

        return ['title' => 'Salaries of '.now()->format('F').' to prepare', 'body' => $people.' '.Str::plural('employee', $people).'. The month ends '.now()->endOfMonth()->format('d M'), 'icon' => 'ph-calendar-check', 'url' => $url, 'loans' => [$url.'#prepare'], 'late' => false, 'rings' => in_array(now()->day, [25, 28], true)];
    }

    /** What belongs to every institution: its own plan, promises made in meetings, and answers to the auditor. @return list<?array<string, mixed>> */
    private function ofOffice(User $user, Institution $institution): array
    {
        $rows = [];
        if ($user->can('billing.manage')) {
            $plan = BillingInvoice::whereIn('status', ['Pending', 'Overdue'])->whereDate('due_date', '<=', $this->by(self::SOON))->get()
                ->map(fn (BillingInvoice $invoice) => $this->entry($this->path('billing.index').'#'.$invoice->id, $invoice->due_date, 'FedhaDesk, '.$invoice->invoice_no, (float) $invoice->amount));
            $now = $institution->currentSubscription;
            $trial = $plan->isEmpty() && $now?->status === 'Trial' && $now->trial_ends_at <= today()->addDays(self::FEW) ? collect([$this->entry($this->path('billing.index').'#trial', $now->trial_ends_at, 'Choose a plan to go on')]) : collect();
            $rows = [$this->row($plan, 'plan invoice', 'to pay', 'ph-receipt', $this->path('billing.index')), $this->row($trial, 'free trial', 'ending', 'ph-hourglass-medium', $this->path('billing.index'))];
        }
        if ($user->can('meetings.use') && $institution->appInstalled('meetings')) {
            $tasks = OnlineMeetingTask::whereNull('done_at')->where('user_id', $user->id)->whereDate('due_on', '<=', $this->by(self::FEW))->get()
                ->map(fn (OnlineMeetingTask $task) => $this->entry($this->path('meet.tasks').'#'.$task->id, $task->due_on, $task->what));
            $rows[] = $this->row($tasks, 'follow-up of a meeting', 'to do', 'ph-check-square', $this->path('meet.tasks'), 'follow-ups of meetings');
        }
        if ($user->can('audit.view')) {
            $findings = AuditFinding::where('status', 'Open')->get()->map(fn (AuditFinding $one) => $this->entry($this->path('audit.findings', ['status' => 'Open']).'#'.$one->id, $one->answer_by, $one->finding_no.', '.$one->title));
            $rows[] = $this->row($findings, 'audit finding', 'to answer', 'ph-magnifying-glass', $this->path('audit.findings', ['status' => 'Open']));
        }

        return $rows;
    }

    /** @return list<?array<string, mixed>> */
    private function ofLoans(User $user): array
    {
        $rows = [];
        // A director answers for every loan, an officer for their own.
        $mine = fn ($loans) => $loans->whereIn('status', ['Disbursed', 'Active'])->when(! $user->can('loans.reassign'), fn ($own) => $own->where('loan_officer_id', $user->id));

        if ($user->can('loans.follow_up')) {
            $soon = RepaymentSchedule::where('balance', '>', 0)->whereDate('due_date', '>=', today())->whereDate('due_date', '<=', $this->by(self::FEW))->whereHas('loan', $mine)->with('loan.client')->get()
                ->map(fn (RepaymentSchedule $part) => $this->entry($this->path('loans.show', $part->loan_id), $part->due_date, (string) $part->loan->client?->full_name, (float) $part->balance));
            $rows[] = $this->row($soon, 'installment', 'to collect', 'ph-calendar-dots', $this->path('loans.active', ['due' => self::FEW]), ringOn: [0]);

            $cases = CollectionCase::open()->whereDate('next_action_on', '<=', today())->whereHas('loan', $mine)->with('loan.client')->get()
                ->map(fn (CollectionCase $case) => $this->entry($this->path('loans.show', $case->loan_id), $case->next_action_on, (string) $case->loan->client?->full_name, $case->amount_late));
            $rows[] = $this->row($cases, 'late borrower', 'to contact', 'ph-phone-call', $this->path('loans.late', ['show' => 'due']), ringOn: [0]);

            $short = CollateralShortfall::whereNull('cured_on')->whereDate('cure_by', '<=', $this->by(self::SOON))->whereHas('loan', $mine)->with('loan.client')->get()
                ->map(fn (CollateralShortfall $one) => $this->entry($this->path('loans.show', $one->loan_id), $one->cure_by, (string) $one->loan->client?->full_name));
            $rows[] = $this->row($short, 'loan', 'whose collateral must be raised', 'ph-shield-warning', $this->path('loans.collaterals'));

            $lines = CreditLine::where('status', CreditLine::OPEN)->whereDate('ends_on', '<=', $this->by(self::MONTH))->with('client')->get()
                ->map(fn (CreditLine $line) => $this->entry($this->path('loans.credit_lines.show', $line), $line->ends_on, (string) $line->client?->full_name));
            $rows[] = $this->row($lines, 'credit line', 'ending', 'ph-arrows-clockwise', $this->path('loans.credit_lines', ['status' => CreditLine::OPEN]));

            $policies = $mine(Loan::query())->where('insurance_choice', LoanCover::OWN)->whereDate('own_policy_until', '<=', $this->by(self::MONTH))->with('client')->get()
                ->map(fn (Loan $loan) => $this->entry($this->path('loans.show', $loan), $loan->own_policy_until, 'Cover of '.$loan->client?->full_name));
            $rows[] = $this->row($policies, 'policy', 'of borrowers ending', 'ph-umbrella');
        }
        if ($user->can('loans.repay')) {
            $cheques = LoanCheque::where('status', LoanCheque::HELD)->whereDate('dated', '<=', $this->by(self::FEW))->with('loan.client')->get()
                ->map(fn (LoanCheque $cheque) => $this->entry($this->path('loans.cheques').'#'.$cheque->id, $cheque->dated, $cheque->cheque_no.', '.$cheque->loan?->client?->full_name, (float) $cheque->amount));
            $rows[] = $this->row($cheques, 'cheque', 'to take to the bank', 'ph-bank', $this->path('loans.cheques'));
        }
        if ($user->can('clients.manage')) {
            $newest = ClientCheck::selectRaw('max(id)')->groupBy('client_id');
            $checks = ClientCheck::whereIn('id', $newest)->where('passed', true)->whereDate('next_on', '<', today())->whereHas('client', fn ($client) => $client->where('is_active', true))->with('client')->get()
                ->map(fn (ClientCheck $check) => $this->entry($this->path('clients.checks').'#'.$check->client_id, $check->next_on, (string) $check->client?->full_name));
            $rows[] = $this->row($checks, 'identity', 'to check again', 'ph-identification-card', $this->path('clients.checks'));
            $rows[] = $this->papersEnding();
        }
        if ($user->can('vicoba.manage') && Tenant::institution()?->appInstalled('vicoba')) {
            $loans = VicobaLoan::where('status', 'Open')->whereDate('due_at', '<=', $this->by(self::SOON))->with('client', 'group')->get()
                ->map(fn (VicobaLoan $loan) => $this->entry($this->path('vicoba.loans.show', $loan), $loan->due_at, $loan->client?->full_name.', '.$loan->group?->name, (float) $loan->balance));
            $rows[] = $this->row($loans, 'group loan', 'to be paid back', 'ph-users-three', $this->path('vicoba.loans'));
        }

        return $rows;
    }

    /** Papers of clients and loans that expire, unless a newer one of the same kind has come. @return array<string, mixed>|null */
    private function papersEnding(): ?array
    {
        $papers = Document::whereIn('documentable_type', [Client::class, Loan::class])->where('verdict', '!=', Document::REFUSED)->whereDate('expires_on', '>=', today()->subDays(self::MONTH))->whereDate('expires_on', '<=', $this->by(self::MONTH))
            ->whereNotExists(fn ($newer) => $newer->from('documents as newer')->whereColumn('newer.documentable_type', 'documents.documentable_type')->whereColumn('newer.documentable_id', 'documents.documentable_id')
                ->whereColumn('newer.type', 'documents.type')->whereColumn('newer.id', '>', 'documents.id')->where('newer.verdict', '!=', Document::REFUSED))
            ->with('documentable')->get()
            ->filter(fn (Document $paper) => $paper->documentable instanceof Client ? $paper->documentable->is_active : in_array($paper->documentable?->status, ['Pending', 'Approved', 'Disbursed', 'Active'], true))
            ->map(fn (Document $paper) => $this->entry($this->path($paper->documentable instanceof Client ? 'clients.show' : 'loans.show', $paper->documentable_id), $paper->expires_on, $paper->type.' of '.($paper->documentable instanceof Client ? $paper->documentable->full_name : $paper->documentable->loan_no)));

        return $this->row($papers, 'paper', 'that expires', 'ph-file-dashed');
    }

    /** @return list<?array<string, mixed>> */
    private function ofSavings(User $user): array
    {
        if (! $user->can('savings.transact') || ! Tenant::institution()?->appInstalled('savings')) {
            return [];
        }
        // What starts again or goes to savings by itself asks nobody for anything.
        $fixed = FixedDeposit::ending(self::SOON)->with('client')->get()
            ->map(fn (FixedDeposit $one) => $this->entry($this->path('savings.fixed_deposits.show', $one), $one->maturity_date, (string) $one->client?->full_name, (float) $one->maturity_amount));
        $recurring = RecurringDeposit::ending(self::SOON)->with('client')->get()
            ->map(fn (RecurringDeposit $one) => $this->entry($this->path('savings.recurring_deposits.show', $one), $one->maturity_date, (string) $one->client?->full_name, (float) $one->balance));

        return [
            $this->row($fixed, 'fixed deposit', 'to pay back', 'ph-vault', $this->path('savings.fixed_deposits', ['ending' => 1])),
            $this->row($recurring, 'recurring deposit', 'to pay back', 'ph-calendar-blank', $this->path('savings.recurring_deposits', ['ending' => 1])),
        ];
    }

    /** @return list<?array<string, mixed>> */
    private function ofInsurer(User $user): array
    {
        $rows = [];
        if ($user->can('ins.cash')) {
            $premium = Instalment::whereDate('due_on', '<=', $this->by(self::SOON))->whereHas('policy', fn ($policy) => $policy->where('status', 'Active'))->with('policy.customer', 'policy.instalmentPlan', 'policy.receipts')->get()
                ->sortByDesc('due_on')->unique('policy_id')->map(function (Instalment $part): ?array {
                    $owed = $part->policy->overdueOn($this->by(self::SOON));
                    // The first instalment that the money received does not reach is the one that waits.
                    $first = $part->policy->instalmentPlan->first(fn (Instalment $one) => $part->policy->overdueOn($one->due_on->toDateString()) > 0) ?? $part;

                    return $owed > 0 ? $this->entry($this->path('ins.policies.show', $part->policy), $first->due_on, $part->policy->customer->name, $owed) : null;
                })->filter();
            $rows[] = $this->row($premium, 'customer', 'to pay premium', 'ph-money', $this->path('ins.premium'));
        }
        if ($user->can('ins.underwrite')) {
            $ending = Policy::where('status', 'Active')->whereDate('ends_on', '>=', today())->whereDate('ends_on', '<=', $this->by(self::MONTH))->whereDoesntHave('renewal')->with('customer')->get()
                ->map(fn (Policy $policy) => $this->entry($this->path('ins.policies.show', $policy), $policy->ends_on, $policy->customer->name));
            $rows[] = $this->row($ending, 'policy', 'to renew', 'ph-arrows-clockwise', $this->path('ins.renewals', ['days' => self::MONTH]));
            $licences = Intermediary::where('is_active', true)->whereDate('licence_expires_on', '<=', $this->by(self::MONTH))->get()
                ->map(fn (Intermediary $one) => $this->entry($this->path('ins.intermediaries').'#'.$one->id, $one->licence_expires_on, $one->name));
            $rows[] = $this->row($licences, 'licence', 'of agents and brokers ending', 'ph-certificate', $this->path('ins.intermediaries'));
        }
        if ($user->can('ins.books')) {
            $treaties = Treaty::whereDate('ends_on', '>=', today()->subDays(self::MONTH))->whereDate('ends_on', '<=', $this->by(self::MONTH))->get()
                ->reject(fn (Treaty $one) => Treaty::where('kind', $one->kind)->where('class', $one->class)->whereDate('ends_on', '>', $one->ends_on)->exists())
                ->map(fn (Treaty $one) => $this->entry($this->path('ins.reinsurance').'#'.$one->id, $one->ends_on, $one->name));
            $rows[] = $this->row($treaties, 'treaty', 'with reinsurers ending', 'ph-handshake', $this->path('ins.reinsurance'));
        }

        return $rows;
    }

    /** What the owner of the platform looks after: who pays, and who is about to decide. @return list<?array<string, mixed>> */
    private function ofPlatform(): array
    {
        $invoices = BillingInvoice::whereIn('status', ['Pending', 'Overdue'])->whereDate('due_date', '<=', $this->by(self::SOON))->with('institution')->get()
            ->map(fn (BillingInvoice $invoice) => $this->entry($this->path('saas.payments', ['show' => 'waiting']).'#'.$invoice->id, $invoice->due_date, (string) $invoice->institution?->name, (float) $invoice->amount));
        $trials = Institution::where('is_active', true)->with('currentSubscription')->get()
            ->filter(fn (Institution $one) => $one->currentSubscription?->status === 'Trial' && $one->currentSubscription->trial_ends_at?->between(today(), today()->addDays(self::FEW)))
            ->map(fn (Institution $one) => $this->entry($this->path('saas.institutions.show', $one), $one->currentSubscription->trial_ends_at, $one->name));
        $ending = Subscription::where('status', 'Active')->where('price_per_month', 0)->whereDate('end_date', '>=', today())->whereDate('end_date', '<=', $this->by(self::SOON))->with('institution')->get()
            ->map(fn (Subscription $one) => $this->entry($this->path('saas.institutions.show', $one->institution_id), $one->end_date, (string) $one->institution?->name));

        return [
            $this->row($invoices, 'plan invoice', 'not paid yet', 'ph-receipt', $this->path('saas.payments', ['show' => 'waiting'])),
            $this->row($trials, 'free trial', 'ending', 'ph-hourglass-medium', $this->path('saas.institutions')),
            $this->row($ending, 'free plan', 'ending', 'ph-hourglass-medium', $this->path('saas.institutions')),
        ];
    }

    /**
     * One line behind the bell for all jobs of a kind. Without a page that lists them it leads to the first.
     *
     * @param  Collection<int, Entry>  $entries
     * @param  list<int>  $ringOn
     * @return array<string, mixed>|null
     */
    private function row(Collection $entries, string $noun, string $verb, string $icon, ?string $url = null, ?string $many = null, bool $rings = true, array $ringOn = self::RING): ?array
    {
        if ($entries->isEmpty()) {
            return null;
        }
        $entries = $entries->sortBy(fn (array $entry) => $entry['on']?->toDateString() ?? '9999')->values();
        $count = $entries->count();
        $first = $entries[0];
        $late = $entries->filter(fn (array $entry) => $entry['on']?->lt(today()))->count();
        $sum = (float) $entries->sum(fn (array $entry) => $entry['amount'] ?? 0);
        $when = match (true) {
            $first['on'] === null => '',
            $late > 0 => $count === 1 ? ', late since '.$first['on']->format('d M Y') : ", since {$first['on']->format('d M Y')}. {$late} late",
            $first['on']->isToday() => ', today',
            default => ', '.$first['on']->format('d M Y'),
        };

        return [
            'title' => $count.' '.($count === 1 ? $noun : $many ?? Str::plural($noun, $count)).' '.$verb,
            'body' => ($sum > 0 ? 'TZS '.number_format($sum).'. ' : '').Str::limit($first['what'], 90).$when,
            'icon' => $icon, 'url' => $count === 1 || ! $url ? Str::before($first['url'], '#') : $url, 'late' => $late > 0,
            // A job that was opened while it was far away counts again on its day, and once more when it is late.
            'loans' => $entries->map(fn (array $entry): string => $entry['url'].(str_contains($entry['url'], '#') ? '-' : '#').match (true) {
                $entry['on'] === null => 'open', $entry['on']->lt(today()) => 'late', $entry['on']->isToday() => 'today', default => 'soon',
            })->unique()->values()->all(),
            'rings' => $rings && $entries->contains(fn (array $entry) => $entry['on'] !== null && in_array((int) today()->diffInDays($entry['on']->copy()->startOfDay()), $ringOn, true)),
        ];
    }

    /** @return Entry */
    private function entry(string $url, ?CarbonInterface $on, string $what, ?float $amount = null): array
    {
        return ['url' => $url, 'on' => $on, 'what' => $what, 'amount' => $amount];
    }

    /** @param  list<array{url: string, on: string, what: string, amount: float}>  $rows  @return Collection<int, Entry> */
    private function due(array $rows): Collection
    {
        return collect($rows)->where('on', '<=', $this->by(self::SOON))->map(fn (array $row) => $this->entry($row['url'], CarbonImmutable::parse($row['on']), $row['what'], $row['amount']))->values();
    }

    /**
     * Counted from the whole ledger, so it is counted again only when something it rests on was written.
     *
     * @param  list<class-string>  $restsOn
     * @param  callable(): list<array<string, mixed>>  $count
     * @return list<array<string, mixed>>
     */
    private function kept(string $what, array $restsOn, callable $count): array
    {
        $stamp = collect($restsOn)->map(fn (string $model) => implode('/', (array) $model::withoutGlobalScopes()->where('institution_id', Tenant::currentId())->toBase()->selectRaw('count(*) as many, max(id) as newest, max(updated_at) as changed')->first()))->implode('|');

        return Cache::remember("coming-{$what}-".Tenant::currentId().'-'.today()->toDateString().'-'.sha1($stamp), now()->addHour(), $count);
    }

    private function by(int $days): string
    {
        return today()->addDays($days)->toDateString();
    }

    private function path(string $route, mixed $parameters = []): string
    {
        return route($route, $parameters, absolute: false);
    }
}
