<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientRefund;
use App\Models\Complaint;
use App\Models\FixedDeposit;
use App\Models\Institution;
use App\Models\InstitutionType;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRecovery;
use App\Models\LoanRepayment;
use App\Models\MoneySending;
use App\Models\RecurringDeposit;
use App\Models\RecurringDepositInstallment;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\ShareMovement;
use App\Models\StrLog;
use App\Models\SystemSetting;
use App\Services\JournalPoster;
use App\Services\ListCards;
use App\Services\LoanBook;
use App\Services\LoanClasses;
use App\Services\LoanScheduleCalculator;
use App\Services\PdfPaper;
use App\Support\Provisioning;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ComplianceController extends Controller
{
    protected function institution(): ?Institution
    {
        return Tenant::institution() ?? Auth::user()->institution;
    }

    public function index()
    {
        $institution = $this->institution();

        return view('compliance.index', [
            'institution' => $institution,
            'openComplaints' => Complaint::where('status', '!=', 'Closed')->count(),
            'strLogged' => StrLog::count(),
            'nplLoans' => app(LoanBook::class)->at(today())->where('days', '>', 90)->count(),
            'dormantCount' => $this->dormantQuery(now()->subDays((int) (SystemSetting::getValue('dormant_days') ?? SavingsAccount::DORMANT_DAYS)))->count(),
        ]);
    }

    public function profileStore(Request $request)
    {
        $institution = $this->institution();
        if (! $institution) {
            return back()->with('error', 'The compliance profile is managed per institution. Use the SaaS Console to open a tenant.');
        }
        $data = $request->validate([
            'mfi_tier' => ['nullable', 'string', 'max:40'],
            'bot_license_no' => ['nullable', 'string', 'max:60'],
            'bot_registration_date' => ['nullable', 'date'],
            'tin_no' => ['nullable', 'string', 'max:40'],
            'bot_supervision' => ['nullable', 'string', 'max:60'],
        ]);

        $institution->update($data);

        if (! $institution->onboarding_complete
            && array_key_exists((string) $institution->mfi_tier, InstitutionType::ABOUT)
            && ! empty($institution->bot_license_no)
            && ! empty($institution->tin_no)) {
            $institution->update(['onboarding_complete' => true]);
        }

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'UPDATE', 'entity_type' => 'InstitutionCompliance',
            'entity_id' => $institution->id, 'entity_code' => $institution->code,
            'summary' => 'Updated compliance profile for '.$institution->name,
            'new_values' => $data, 'ip_address' => $request->ip(),
            'user_agent' => $request->header('User-Agent'),
            'institution_id' => $institution->id,
        ]);

        return back()->with('success', 'Compliance profile updated.');
    }

    public function classification(Request $request)
    {
        $request->validate(['as_of' => ['nullable', 'date', 'before_or_equal:today']]);
        $asOf = $request->input('as_of') ?: today()->toDateString();
        $return = $this->classificationData(Carbon::parse($asOf));

        $view = $request->query('view');
        if ($view === 'csv') {
            return $this->csvExport(
                ['Classification', 'Number of Loans', 'Outstanding (TZS)', 'Provision %', 'Provision (TZS)', 'Net of Provision (TZS)'],
                $return['rows'],
                'BOT_LoanClassification_'.$asOf.'.csv'
            );
        }
        if ($view === 'pdf') {
            return $this->pdfExport('compliance.partials.classification_pdf', [
                'institution' => $this->institution(), 'return' => $return, 'asOf' => $asOf,
            ], 'BOT_LoanClassification_'.$asOf.'.pdf');
        }

        return view('compliance.classification', ['institution' => $this->institution(), 'return' => $return, 'asOf' => $asOf]);
    }

    /** @return array{rows: list<array<int, mixed>>, grand: array{count: int, amount: float, provision: float}, npl: float, nplRatio: float, nplFrom: string} */
    protected function classificationData(Carbon $asOf): array
    {
        $classes = app(LoanClasses::class);
        $bands = $classes->bands($this->institution()?->id);
        $sums = array_map(fn (array $band): array => ['count' => 0, 'amount' => 0.0], $bands);

        $book = app(LoanBook::class)->at($asOf);
        $places = $classes->place($book, $bands, $asOf, $classes->perClient($this->institution()?->id));
        foreach ($book as $position) {
            $index = $places[$position['loan']->id];
            $sums[$index]['count']++;
            $sums[$index]['amount'] += $position['principal'];
        }

        $rows = [];
        $grand = ['count' => 0, 'amount' => 0.0, 'provision' => 0.0];
        $npl = 0.0;
        $nplFrom = Provisioning::nonPerformingFrom($bands);

        foreach ($bands as $index => $band) {
            ['count' => $count, 'amount' => $amount] = $sums[$index];
            $provision = round($amount * $band['rate'], 2);
            $rows[] = [$band['classification'], $count, number_format($amount, 2), number_format($band['rate'] * 100, 2).'%', number_format($provision, 2), number_format($amount - $provision, 2)];
            $grand['count'] += $count;
            $grand['amount'] += $amount;
            $grand['provision'] += $provision;
            $npl += $index >= $nplFrom ? $amount : 0;
        }

        $total = $grand['amount'];
        $rows[] = [
            'TOTAL', $grand['count'], number_format($total, 2),
            number_format($total > 0 ? $grand['provision'] / $total * 100 : 0, 2).'%',
            number_format($grand['provision'], 2), number_format($total - $grand['provision'], 2),
        ];

        return ['rows' => $rows, 'grand' => $grand, 'npl' => $npl, 'nplRatio' => $total > 0 ? $npl / $total : 0, 'nplFrom' => $bands[$nplFrom]['classification']];
    }

    public function statistical(Request $request)
    {
        $year = $request->input('year', now()->year);
        $qtr = $request->input('quarter', 'Q1');
        $data = $this->statisticalData((int) $year, (int) substr($qtr, 1));

        $view = $request->query('view');
        if ($view === 'csv') {
            return $this->csvExport(
                ['Indicator', 'Value'],
                array_map(fn ($k, $v) => [$k, is_numeric($v) ? number_format($v, 2) : $v], array_keys($data['metrics']), array_values($data['metrics'])),
                'BOT_StatisticalReturn_'.$qtr.'-'.$year.'.csv'
            );
        }
        if ($view === 'pdf') {
            return $this->pdfExport('compliance.partials.statistical_pdf', [
                'institution' => $this->institution(), 'data' => $data, 'year' => $year, 'qtr' => $qtr,
            ], 'BOT_StatisticalReturn_'.$qtr.'-'.$year.'.pdf');
        }

        return view('compliance.statistical', ['institution' => $this->institution(), 'data' => $data, 'year' => $year, 'qtr' => $qtr]);
    }

    protected function statisticalData(int $year, int $quarter): array
    {
        $months = [(($quarter - 1) * 3) + 1, (($quarter - 1) * 3) + 2, (($quarter - 1) * 3) + 3];
        $periodStart = Carbon::create($year, $months[0], 1)->startOfMonth();
        $periodEnd = Carbon::create($year, $months[2], 1)->endOfMonth();

        // Every loan paid out in the quarter, including those already repaid or written off.
        $loansInPeriod = Loan::whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off'])
            ->whereDate('disbursement_date', '>=', $periodStart->toDateString())
            ->whereDate('disbursement_date', '<=', $periodEnd->toDateString())
            ->get();

        // The portfolio at the end of the quarter, or today while the quarter is still running.
        $activeLoans = app(LoanBook::class)->at($periodEnd->copy()->min(today()));
        $portfolio = $activeLoans->sum('principal');
        $atRisk = $activeLoans->where('days', '>', 30)->sum('principal');

        $metrics = [
            'Reporting Period' => $periodStart->format('M Y').' – '.$periodEnd->format('M Y'),
            'Total Clients' => Client::count(),
            'Active Loans' => $activeLoans->count(),
            'Loans Disbursed in Period' => $loansInPeriod->count(),
            'Amount Disbursed in Period (TZS)' => round($loansInPeriod->sum('disbursed_amount')),
            'Gross Loan Portfolio (TZS)' => round($portfolio),
            'PAR > 30 Days (TZS)' => round($atRisk),
            'PAR > 30 Days (%)' => $portfolio > 0 ? round($atRisk / $portfolio * 100, 2) : 0,
            'Total Savings Accounts' => SavingsAccount::count(),
            'Total Savings Balance (TZS)' => round(SavingsAccount::sum('balance')),
            'Fixed Deposits (TZS)' => round(FixedDeposit::whereIn('status', ['Active', 'Matured'])->sum('principal_amount')),
            'Avg Lending Rate (% per year)' => round(LoanProduct::where('is_active', true)->get()
                ->avg(fn ($p) => app(LoanScheduleCalculator::class)->nominalAnnualRate($p->loanTerms())) ?? 0, 2),
            'Open Complaints' => Complaint::where('status', '!=', 'Closed')->count(),
            'STRs Logged' => StrLog::count(),
        ];

        return [
            'metrics' => $metrics,
            'periodStart' => $periodStart,
            'periodEnd' => $periodEnd,
        ];
    }

    public function ctr(Request $request)
    {
        $threshold = (float) (SystemSetting::getValue('ctr_threshold') ?? 10000000);
        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', today()->toDateString());
        $rows = $this->ctrRows($threshold, $from, $to);

        if ($request->query('view') === 'csv') {
            return $this->csvExport(
                ['Payment Date', 'Client', 'Transaction Type', 'Method', 'Amount (TZS)', 'Reference'],
                $rows, 'CTR_Register_'.$from.'_'.$to.'.csv');
        }

        return view('compliance.ctr', [
            'institution' => $this->institution(), 'threshold' => $threshold,
            'from' => $from, 'to' => $to, 'rows' => $rows,
        ]);
    }

    /**
     * Cash and other money a client moved on one day, added up: a client who splits a large
     * amount into small ones on the same day is reported too. One row per client and day.
     *
     * @return list<array<int, string>>
     */
    protected function ctrRows(float $threshold, string $from, string $to): array
    {
        $moves = collect();
        $add = fn (?Client $client, $date, string $type, ?string $method, float $amount, ?string $reference) => $moves->push([
            'client' => $client, 'date' => Carbon::parse($date)->toDateString(), 'type' => $type,
            'method' => str_replace('_', ' ', $method ?: 'Cash'), 'amount' => $amount, 'reference' => (string) $reference,
        ]);

        LoanRepayment::with('loan.client')->whereDate('payment_date', '>=', $from)->whereDate('payment_date', '<=', $to)
            ->whereNotIn('payment_method', [JournalPoster::FROM_SAVINGS, JournalPoster::OWN_COVER, JournalPoster::TOP_UP, JournalPoster::FROM_SALARY])->get()
            ->each(fn ($row) => $add($row->loan?->client, $row->payment_date, 'Loan repayment', $row->payment_method, (float) $row->amount, $row->payment_no));

        // What went to borrowers, net of fees. A payout that was undone or came back moved nothing.
        MoneySending::with(['loan.client', 'loan.vendor'])->whereDate('sent_on', '>=', $from)->whereDate('sent_on', '<=', $to)->whereNotIn('status', [MoneySending::TAKEN_BACK, MoneySending::NOT_RECEIVED])->get()
            ->each(fn ($row) => $add($row->loan?->client, $row->sent_on, $row->loan?->givesGoods() ? 'Loan paid to the seller' : 'Loan payout', $row->method, (float) $row->amount, $row->reference ?: $row->loan?->loan_no));
        LoanRecovery::with('loan.client')->whereNull('reversed_at')->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)->whereNotIn('payment_method', [JournalPoster::FROM_SAVINGS, JournalPoster::OWN_COVER])->get()
            ->each(fn ($row) => $add($row->loan?->client, $row->paid_on, 'Payment of a written-off loan', $row->payment_method, (float) $row->amount, $row->receipt_no));
        ClientRefund::with('loan.client')->whereNull('reversed_at')->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)->where('payment_method', '!=', JournalPoster::FROM_SAVINGS)->get()
            ->each(fn ($row) => $add($row->loan?->client, $row->paid_on, 'Money given back to a borrower', $row->payment_method, (float) $row->amount, $row->reference ?: $row->loan?->loan_no));

        SavingsTransaction::with('account.client')->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to)
            ->whereIn('type', ['Deposit', 'Withdrawal'])->whereNull('reversed_at')
            ->where(fn ($query) => $query->whereNull('payment_method')->orWhereNotIn('payment_method', [JournalPoster::FROM_SAVINGS, JournalPoster::BROUGHT_OVER]))->get()
            ->each(fn ($row) => $add($row->account?->client, $row->created_at, 'Savings '.strtolower($row->type), $row->payment_method, (float) $row->amount, $row->reference));

        $inside = [JournalPoster::FROM_SAVINGS, JournalPoster::BROUGHT_OVER];
        // What was put in, and the interest not paid out before, less the tax on that part.
        $handed = function (float $principal, FixedDeposit|RecurringDeposit $row): float {
            $interest = (float) $row->interest_paid;
            $rest = max(0, $interest - (float) $row->interest_paid_out);

            return round($principal + ($interest > 0 ? $rest - (float) $row->tax_withheld * $rest / $interest : 0), 2);
        };
        ShareMovement::with('account.client')->whereDate('moved_on', '>=', $from)->whereDate('moved_on', '<=', $to)->whereNull('reversed_at')->whereNotIn('payment_method', $inside)->get()
            ->each(fn ($row) => $add($row->account?->client, $row->moved_on, 'Shares '.strtolower($row->type), $row->payment_method, (float) $row->amount, 'Shares '.$row->id));
        FixedDeposit::with('client')->whereDate('start_date', '>=', $from)->whereDate('start_date', '<=', $to)->whereNull('renewed_from_id')->where('status', '!=', 'Cancelled')
            ->where(fn ($query) => $query->whereNull('payment_method')->orWhereNotIn('payment_method', $inside))->get()
            ->each(fn ($row) => $add($row->client, $row->start_date, 'Fixed deposit', $row->payment_method, (float) $row->principal_amount, $row->deposit_no));
        FixedDeposit::with('client')->where('status', 'Closed')->whereDate('closed_date', '>=', $from)->whereDate('closed_date', '<=', $to)->where(fn ($query) => $query->whereNull('paid_into')->orWhere('paid_into', '!=', JournalPoster::FROM_SAVINGS))->get()
            ->each(fn ($row) => $add($row->client, $row->closed_date, 'Fixed deposit paid back', $row->paid_into, $handed((float) $row->principal_amount, $row), $row->deposit_no));
        RecurringDepositInstallment::with('recurringDeposit.client')->whereHas('recurringDeposit')->where('status', 'Paid')->whereDate('paid_date', '>=', $from)->whereDate('paid_date', '<=', $to)->where(fn ($query) => $query->whereNull('payment_method')->orWhere('payment_method', '!=', JournalPoster::FROM_SAVINGS))->get()
            ->each(fn ($row) => $add($row->recurringDeposit->client, $row->paid_date, 'Contribution to a deposit', $row->payment_method, (float) $row->amount, $row->recurringDeposit->deposit_no));
        RecurringDeposit::with('client')->where('status', 'Closed')->whereDate('closed_date', '>=', $from)->whereDate('closed_date', '<=', $to)->where(fn ($query) => $query->whereNull('paid_into')->orWhere('paid_into', '!=', JournalPoster::FROM_SAVINGS))->get()
            ->each(fn ($row) => $add($row->client, $row->closed_date, 'Recurring deposit paid back', $row->paid_into, $handed((float) $row->installment_amount * $row->paid_installments, $row), $row->deposit_no));

        return $moves->groupBy(fn (array $move) => $move['date'].'|'.($move['client']?->id ?? 'none-'.$move['reference']))
            ->filter(fn ($day) => $day->sum('amount') >= $threshold)
            ->sortKeys()
            ->map(function ($day) use ($threshold): array {
                $list = fn (string $key): string => $day->pluck($key)->filter()->unique()->implode(' + ');
                $split = $day->max('amount') < $threshold ? ' ('.$day->count().' transactions, each below the limit)' : '';

                return [Carbon::parse($day->first()['date'])->format('d/m/Y'), $day->first()['client']?->full_name ?? '—', $list('type').$split, $list('method'), number_format($day->sum('amount'), 2), $list('reference')];
            })->values()->all();
    }

    public function strIndex(Request $request)
    {
        $strs = StrLog::with(['client', 'reporter'])->latest('transaction_date')->get();

        if ($request->query('view') === 'csv') {
            return $this->csvExport(
                ['Reference', 'Date', 'Client', 'Account', 'Channel', 'Amount (TZS)', 'Reason', 'Status'],
                $strs->map(fn ($s) => [
                    $s->reference_no, $s->transaction_date->format('d/m/Y'),
                    $s->client?->full_name ?? $s->complainant_name ?? '—',
                    $s->account_no ?? '—', $s->channel ?? '—',
                    number_format($s->amount, 2), $s->reason, $s->status,
                ])->toArray(), 'STR_Log_Export.csv');
        }

        return view('compliance.str', ['institution' => $this->institution(), 'strs' => $strs, 'cards' => app(ListCards::class)->suspicious($strs), 'clients' => Client::orderBy('first_name')->get()]);
    }

    public function strStore(Request $request)
    {
        $data = $request->validate([
            'client_id' => ['nullable', Tenant::exists('clients')],
            'complainant_name' => ['nullable', 'string', 'max:255'],
            'account_no' => ['nullable', 'string', 'max:60'],
            'transaction_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0'],
            'channel' => ['nullable', 'string', 'max:40'],
            'reason' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
        ]);

        $data['institution_id'] = Tenant::idForCreate();
        $data['reported_by'] = Auth::id();
        $data['reference_no'] = 'STR-'.date('Y').'-'.str_pad((StrLog::withoutGlobalScopes()->max('id') ?? 0) + 1, 4, '0', STR_PAD_LEFT);
        $data['status'] = 'Logged';

        StrLog::create($data);

        return redirect()->route('compliance.str')->with('success', 'Suspicious transaction logged ('.$data['reference_no'].').');
    }

    public function strStatus(Request $request, StrLog $str)
    {
        $request->validate(['status' => ['required', 'in:Logged,Under_Review,Filed']]);
        $str->update(['status' => $request->input('status')]);

        return back()->with('success', 'STR '.$str->reference_no.' marked as '.$request->input('status').'.');
    }

    public function fiuIndex(Request $request)
    {
        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', today()->toDateString());
        $threshold = (float) (SystemSetting::getValue('ctr_threshold') ?? 10000000);

        return view('compliance.fiu', [
            'institution' => $this->institution(),
            'from' => $from, 'to' => $to, 'threshold' => $threshold,
            'ctrCount' => count($this->ctrRows($threshold, $from, $to)),
            'strCount' => StrLog::whereBetween('transaction_date', [$from, $to])->count(),
        ]);
    }

    /**
     * Consolidated FIU submission file (AML Act No. 9 of 2021): an institution
     * header block followed by CTR and STR sections in a fixed column layout.
     */
    public function fiuExport(Request $request)
    {
        $institution = $this->institution();
        if (! $institution) {
            return back()->with('error', 'FIU submissions are generated per institution. Use the SaaS Console to open a tenant.');
        }
        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', today()->toDateString());
        $threshold = (float) (SystemSetting::getValue('ctr_threshold') ?? 10000000);

        $ctrs = $this->ctrRows($threshold, $from, $to);
        $strs = StrLog::with('client')
            ->whereBetween('transaction_date', [$from, $to])
            ->orderBy('transaction_date')->get();

        $lines = [];

        $lines[] = 'FIU_SUBMISSION';
        $lines[] = 'Institution,'.$this->csvCell($institution->name);
        $lines[] = 'TIN,'.$this->csvCell($institution->tin_no ?? '');
        $lines[] = 'BOT_Licence,'.$this->csvCell($institution->bot_license_no ?? '');
        $lines[] = 'MFI_Tier,'.$this->csvCell($institution->mfi_tier ?? '');
        $lines[] = 'Period_From,'.$from;
        $lines[] = 'Period_To,'.$to;
        $lines[] = 'Generated,'.now()->format('Y-m-d H:i:s');
        $lines[] = '';

        $lines[] = 'SECTION,CTR';
        $lines[] = 'Date,Client,Type,Method,Amount_TZS,Reference';
        foreach ($ctrs as $row) {
            $lines[] = implode(',', array_map(fn ($cell) => $this->csvCell((string) $cell), $row));
        }

        $lines[] = '';
        $lines[] = 'SECTION,STR';
        $lines[] = 'Reference,Date,Client,Account,Channel,Amount_TZS,Reason,Status';
        foreach ($strs as $s) {
            $lines[] = implode(',', [
                $s->reference_no, $s->transaction_date?->format('d/m/Y'),
                $this->csvCell($s->client?->full_name ?? $s->complainant_name ?? ''),
                $this->csvCell($s->account_no ?? ''), $this->csvCell($s->channel ?? ''),
                number_format((float) $s->amount, 2), $this->csvCell($s->reason),
                $s->status,
            ]);
        }

        $output = "\xEF\xBB\xBF".implode("\n", $lines)."\n";

        return response($output)->withHeaders([
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="FIU_Submission_'.$from.'_'.$to.'.csv"',
        ]);
    }

    public function crb(Request $request)
    {
        $borrowers = $this->crbRows();

        return view('compliance.crb', [
            'institution' => $this->institution(),
            'borrowers' => $borrowers,
            'consented' => Client::where('consent_shared', true)->count(),
            'excluded' => Client::where('consent_shared', false)->count(),
        ]);
    }

    public function crbExport(Request $request)
    {
        $headers = [
            'Client_No', 'Full_Name', 'Gender', 'Date_of_Birth', 'ID_Type', 'ID_Number',
            'Phone', 'Occupation', 'Address', 'Consent', 'Consent_Date', 'PEP_Flag',
            'Loan_No', 'Product', 'Status', 'Disbursement_Date', 'Disbursed_TZS',
            'Tenor_Months', 'Rate', 'Outstanding_TZS', 'Arrears_Days', 'Classification',
        ];

        return $this->csvExport($headers, $this->crbRows(), 'CRB_CreditInformation_'.today()->format('Ymd').'.csv');
    }

    /**
     * Borrower credit information rows for Credit Reference Bureau / LRSS-style
     * reporting (BOT Reg 38(3) consent gate: only consented clients are included).
     */
    protected function crbRows(): array
    {
        $rows = [];

        Loan::with(['client', 'product', 'schedules'])
            ->whereIn('status', ['Disbursed', 'Active'])
            ->get()
            ->each(function ($loan) use (&$rows) {
                $client = $loan->client;
                if (! $client || ! $client->consent_shared) {
                    return;
                }

                $rows[] = [
                    $this->csvCell($client->client_no ?? $client->id),
                    $this->csvCell($client->full_name),
                    (string) ($client->gender ?? ''),
                    $client->date_of_birth?->format('Y-m-d') ?? '',
                    $this->csvCell($client->id_type ?? ''),
                    $this->csvCell($client->id_number ?? ''),
                    $this->csvCell($client->phone ?? ''),
                    $this->csvCell($client->occupation ?? ''),
                    $this->csvCell($client->address ?? ''),
                    $client->consent_shared ? 'YES' : 'NO',
                    $client->consent_date?->format('Y-m-d') ?? '',
                    $client->is_pep ? 'YES' : 'NO',
                    $this->csvCell($loan->loan_no),
                    $this->csvCell($loan->product?->name ?? ''),
                    (string) $loan->status,
                    $loan->disbursement_date?->format('Y-m-d') ?? '',
                    number_format((float) $loan->disbursed_amount ?? $loan->approved_amount, 2),
                    $loan->tenor.' '.$loan->tenor_unit,
                    (string) $loan->interest_rate,
                    number_format((float) $loan->outstandingBalance, 2),
                    (string) $loan->daysOverdue(),
                    $this->csvCell($loan->classification ?? ''),
                ];
            });

        usort($rows, fn ($a, $b) => strcmp($a[0], $b[0]));

        return $rows;
    }

    protected function dormantQuery(Carbon $threshold)
    {
        return SavingsAccount::with('client', 'product')->untouchedSince($threshold)
            ->withMax(['transactions as last_activity' => fn ($query) => $query->whereIn('type', SavingsTransaction::BY_CLIENT)], 'created_at');
    }

    public function dormant(Request $request)
    {
        $days = (int) ($request->input('days') ?? SystemSetting::getValue('dormant_days') ?? SavingsAccount::DORMANT_DAYS);
        $threshold = now()->subDays($days);

        $rows = $this->dormantQuery($threshold)->get()->map(fn ($a) => [
            $a->account_no, $a->client?->full_name ?? '—', $a->product?->name ?? '—',
            $a->status, number_format($a->balance, 2), Carbon::parse($a->last_activity ?? $a->opened_at)->format('d/m/Y'),
        ])->toArray();

        if ($request->query('view') === 'csv') {
            return $this->csvExport(
                ['Account No', 'Client', 'Product', 'Status', 'Balance (TZS)', 'Last Activity'],
                $rows, 'Dormant_Accounts_'.$days.'days.csv');
        }

        $accounts = $this->dormantQuery($threshold)->get();

        return view('compliance.dormant', [
            'institution' => $this->institution(), 'days' => $days,
            'accounts' => $accounts, 'cards' => app(ListCards::class)->dormant($accounts, $days),
        ]);
    }

    public function rates(Request $request)
    {
        $products = LoanProduct::with('loans')->get()->map(function ($p) {
            $loans = $p->loans->whereIn('status', ['Disbursed', 'Active']);

            return [
                'name' => $p->name,
                'rate' => $p->interest_rate.'% '.(LoanProduct::RATE_PERIODS[$p->rate_frequency] ?? 'per month').' ('.ucfirst(str_replace('_', ' ', $p->interest_method ?? 'flat')).')',
                'products_count' => $p->loans->count(),
                'portfolio' => round($loans->sum(fn ($l) => $l->outstandingPrincipal)),
            ];
        });

        if ($request->query('view') === 'csv') {
            return $this->csvExport(
                ['Product', 'Interest Rate', 'Loans', 'Portfolio (TZS)'],
                $products->map(fn ($r) => array_values($r))->toArray(), 'Lending_Rates.csv');
        }

        return view('compliance.rates', ['institution' => $this->institution(), 'products' => $products]);
    }

    public function complaints(Request $request)
    {
        $complaints = Complaint::with(['client', 'resolver'])->latest('received_at')->get();

        if ($request->query('view') === 'csv') {
            return $this->csvExport(
                ['Received', 'Answer by', 'Complainant', 'Contact', 'Client', 'Category', 'Channel', 'Priority', 'Status', 'Description', 'Answer', 'Resolved'],
                $complaints->map(fn ($c) => [
                    $c->received_at->format('d/m/Y'), $c->answerBy()->format('d/m/Y'), $c->complainant_name, $c->contact ?? '—',
                    $c->client?->full_name ?? '—', $c->category ?? '—', $c->channel ?? '—',
                    $c->priority, $c->status, $c->description, $c->response ?? '—', $c->resolved_at?->format('d/m/Y') ?? '—',
                ])->toArray(), 'Consumer_Complaints.csv');
        }

        return view('compliance.complaints', [
            'complaints' => $complaints,
            'open' => $complaints->filter(fn (Complaint $complaint) => $complaint->isOpen()),
            'daysToAnswer' => $complaints->whereNotNull('resolved_at')->avg(fn (Complaint $complaint) => $complaint->received_at->diffInDays($complaint->resolved_at)),
            'insurer' => (bool) Tenant::institution()?->isInsurer(),
            'clients' => Client::orderBy('first_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'client_no']),
        ]);
    }

    public function complaintStore(Request $request)
    {
        $data = $request->validate([
            'client_id' => ['nullable', Tenant::exists('clients')],
            'complainant_name' => ['required', 'string', 'max:255'],
            'contact' => ['nullable', 'string', 'max:120'],
            'channel' => ['nullable', 'string', 'max:40'],
            'category' => ['nullable', 'string', 'max:60'],
            'description' => ['required', 'string'],
            'priority' => ['nullable', 'string', 'max:20'],
            'received_at' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $data['institution_id'] = Tenant::idForCreate();
        $data['status'] = 'Open';
        $data['created_by'] = Auth::id();

        Complaint::create($data);

        return back()->with('success', 'Complaint registered. Answer it by '.Carbon::parse($data['received_at'])->addDays(Complaint::DAYS_TO_ANSWER)->format('d M Y').'.');
    }

    public function complaintResolve(Request $request, Complaint $complaint)
    {
        $data = $request->validate([
            'status' => ['required', 'in:In_Progress,Resolved,Closed'],
            // The complainant is owed an answer, not only a changed status.
            'response' => ['nullable', 'required_unless:status,In_Progress', 'string', 'max:2000'],
        ]);

        $complaint->update(array_merge($data, [
            'resolved_by' => Auth::id(),
            'resolved_at' => in_array($data['status'], ['Resolved', 'Closed']) ? today() : null,
        ]));

        return back()->with('success', 'Complaint updated.');
    }

    protected function csvExport(array $headers, array $rows, string $filename)
    {
        $this->ensurePlanIncludes('csv_export', 'CSV exports');

        $output = "\xEF\xBB\xBF";
        $output .= implode(',', array_map(fn ($h) => $this->csvCell($h), $headers))."\n";
        foreach ($rows as $row) {
            $output .= implode(',', array_map(fn ($c) => $this->csvCell((string) $c), $row))."\n";
        }

        return response($output)->withHeaders([
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    protected function csvCell(string $value): string
    {
        $value = str_replace(["\r", "\n"], ' ', $value);
        // A name typed as a formula must open in a spreadsheet as text.
        if (preg_match('/^[=+@\t]|^-(?![\d.])/', $value)) {
            $value = "'".$value;
        }
        if (str_contains($value, ',') || str_contains($value, '"')) {
            $value = '"'.str_replace('"', '""', $value).'"';
        }

        return $value;
    }

    protected function pdfExport(string $view, array $data, string $filename)
    {
        $this->ensurePlanIncludes('pdf_reports', 'PDF returns');

        return PdfPaper::show($view, $data, $filename);
    }
}
