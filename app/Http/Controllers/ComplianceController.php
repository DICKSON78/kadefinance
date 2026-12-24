<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Complaint;
use App\Models\FixedDeposit;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\ProvisioningRule;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\StrLog;
use App\Models\SystemSetting;
use App\Services\LoanScheduleCalculator;
use App\Support\Provisioning;
use App\Support\Tenant;
use Carbon\Carbon;
use Dompdf\Dompdf;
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
            'nplLoans' => Loan::whereIn('status', ['Disbursed', 'Active'])->get()->filter(fn ($l) => $l->daysOverdue() > 90)->count(),
            'dormantCount' => $this->dormantQuery(now()->subDays((int) (SystemSetting::getValue('dormant_days') ?? 90)))->count(),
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
            && in_array($institution->mfi_tier, ['Tier 2', 'Tier 3', 'Tier 4', 'VICOBA'])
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
        $asOf = $request->input('as_of', today()->toDateString());
        $return = $this->classificationData(Carbon::parse($asOf));

        $view = $request->query('view');
        if ($view === 'csv') {
            return $this->csvExport(
                ['Classification', 'Number of Loans', 'Outstanding (TZS)', 'Provision %', 'Provision (TZS)', 'Total Amount (TZS)'],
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

    protected function classificationData(Carbon $asOf): array
    {
        $loans = Loan::whereIn('status', ['Disbursed', 'Active'])->with('schedules')->get();
        $institution = $this->institution();
        $tier = $institution?->mfi_tier;
        $dbRules = ProvisioningRule::where('is_active', true)->orderBy('min_par_days')->get();
        $bands = Provisioning::rulesFor($dbRules, $tier);

        $labels = array_values(array_unique(array_column($bands, 'classification')));
        $classes = array_fill_keys($labels ?: ['Current', 'Especially Mentioned', 'Substandard', 'Doubtful', 'Loss'], []);

        foreach ($loans as $loan) {
            $days = $loan->daysOverdue();
            [$class, $rate] = Provisioning::classify($days, $tier);

            $matched = null;
            foreach ($bands as $band) {
                if ($days >= $band['min'] && ($band['max'] === null || $days <= $band['max'])) {
                    $matched = $band;
                    break;
                }
            }
            $rate = $matched ? $matched['rate'] : $rate;

            if (! isset($classes[$class])) {
                $classes[$class] = [];
            }
            $classes[$class][] = ['principal' => (float) $loan->outstandingBalance, 'rate' => $rate];
        }

        $rows = [];
        $grand = ['count' => 0, 'amount' => 0.0, 'provision' => 0.0, 'rate' => 0.0];

        foreach ($classes as $class => $items) {
            $count = count($items);
            $amount = array_sum(array_column($items, 'principal'));
            $rate = $count ? (round(array_sum(array_column($items, 'rate')) / $count, 4)) : (array_column($bands, 'rate')[0] ?? 0);
            $provision = $amount * $rate;
            $rows[] = [
                $class,
                $count,
                number_format($amount, 2),
                number_format($rate * 100, 2).'%',
                number_format($provision, 2),
                number_format($amount + $provision, 2),
            ];
            $grand['count'] += $count;
            $grand['amount'] += $amount;
            $grand['provision'] += $provision;
        }

        $totalPortfolio = $grand['amount'];
        $rows[] = [
            'TOTAL',
            $grand['count'],
            number_format($grand['amount'], 2),
            $totalPortfolio > 0 ? number_format($grand['provision'] / $totalPortfolio * 100, 2).'%' : '0.00%',
            number_format($grand['provision'], 2),
            number_format($grand['amount'] + $grand['provision'], 2),
        ];

        $npl = array_sum(array_map(fn ($r) => (float) str_replace(',', '', $r[2]), array_slice($rows, 1, 3))) + (float) str_replace(',', '', $rows[4][2] ?? (str_replace(',', '', $rows[count($rows) - 2][2]) ?? 0));
        $nplRatio = $totalPortfolio > 0 ? $npl / $totalPortfolio : 0;

        return ['rows' => $rows, 'grand' => $grand, 'npl' => $npl, 'nplRatio' => $nplRatio];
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

        $activeLoans = Loan::whereIn('status', ['Disbursed', 'Active'])->get();

        // The portfolio is principal: interest not yet earned is not an asset.
        $portfolio = $activeLoans->sum(fn ($l) => $l->outstandingPrincipal);
        $atRisk = $activeLoans->sum(fn ($l) => $l->daysOverdue() > 30 ? $l->outstandingPrincipal : 0);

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

    protected function ctrRows(float $threshold, string $from, string $to): array
    {
        $rows = [];

        $repayments = LoanRepayment::with('loan.client')
            ->whereBetween('payment_date', [$from, $to])
            ->where('amount', '>=', $threshold)
            ->get();
        foreach ($repayments as $r) {
            $rows[] = [$r->payment_date->format('d/m/Y'), $r->loan?->client?->full_name ?? '—', 'Loan Repayment', $r->payment_method ?? 'Cash', number_format($r->amount, 2), $r->payment_no ?? ''];
        }

        $savings = SavingsTransaction::with('account.client')
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->whereIn('type', ['Deposit', 'Withdrawal'])
            ->where('amount', '>=', $threshold)
            ->get();
        foreach ($savings as $s) {
            $rows[] = [$s->created_at->format('d/m/Y'), $s->account?->client?->full_name ?? '—', 'Savings '.$s->type, $s->description ?? '—', number_format($s->amount, 2), $s->reference ?? ''];
        }

        usort($rows, fn ($a, $b) => strcmp($a[0], $b[0]));

        return $rows;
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

        return view('compliance.str', ['institution' => $this->institution(), 'strs' => $strs, 'clients' => Client::orderBy('first_name')->get()]);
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
            $lines[] = implode(',', $row);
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
        return SavingsAccount::with('client')->where('status', 'Active')
            ->where('updated_at', '<', $threshold->toDateTimeString());
    }

    public function dormant(Request $request)
    {
        $days = (int) ($request->input('days') ?? SystemSetting::getValue('dormant_days') ?? 90);
        $threshold = now()->subDays($days);

        $rows = $this->dormantQuery($threshold)->get()->map(fn ($a) => [
            $a->account_no, $a->client?->full_name ?? '—', $a->product?->name ?? '—',
            $a->status, number_format($a->balance, 2), $a->updated_at->format('d/m/Y'),
        ])->toArray();

        if ($request->query('view') === 'csv') {
            return $this->csvExport(
                ['Account No', 'Client', 'Product', 'Status', 'Balance (TZS)', 'Last Activity'],
                $rows, 'Dormant_Accounts_'.$days.'days.csv');
        }

        return view('compliance.dormant', [
            'institution' => $this->institution(), 'days' => $days,
            'accounts' => $this->dormantQuery($threshold)->get(),
        ]);
    }

    public function rates(Request $request)
    {
        $products = LoanProduct::with('loans')->get()->map(function ($p) {
            $loans = $p->loans->whereIn('status', ['Disbursed', 'Active']);

            return [
                'name' => $p->name,
                'rate' => $p->interest_rate.'% per '.($p->rate_frequency === 'annually' ? 'year' : 'month').' ('.ucfirst(str_replace('_', ' ', $p->interest_method ?? 'flat')).')',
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
                ['Received', 'Complainant', 'Client', 'Category', 'Channel', 'Priority', 'Status', 'Description'],
                $complaints->map(fn ($c) => [
                    $c->received_at->format('d/m/Y'), $c->complainant_name,
                    $c->client?->full_name ?? '—', $c->category ?? '—', $c->channel ?? '—',
                    $c->priority, $c->status, $c->description,
                ])->toArray(), 'Consumer_Complaints.csv');
        }

        return view('compliance.complaints', [
            'institution' => $this->institution(), 'complaints' => $complaints,
            'clients' => Client::orderBy('first_name')->get(),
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
            'received_at' => ['required', 'date'],
        ]);

        $data['institution_id'] = Tenant::idForCreate();
        $data['status'] = 'Open';
        $data['created_by'] = Auth::id();

        Complaint::create($data);

        return back()->with('success', 'Complaint registered. BOT consumer-protection SLA tracking started.');
    }

    public function complaintResolve(Request $request, Complaint $complaint)
    {
        $data = $request->validate([
            'status' => ['required', 'in:In_Progress,Resolved,Closed'],
            'response' => ['nullable', 'string'],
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
        if (str_contains($value, ',') || str_contains($value, '"')) {
            $value = '"'.str_replace('"', '""', $value).'"';
        }

        return $value;
    }

    protected function pdfExport(string $view, array $data, string $filename)
    {
        $this->ensurePlanIncludes('pdf_reports', 'PDF returns');

        $html = view($view, $data)->render();
        $dompdf = new Dompdf([
            'isRemoteEnabled' => true,
            'defaultFont' => 'dejavu sans',
        ]);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $dompdf->stream($filename, ['Attachment' => true]);
        exit;
    }
}
