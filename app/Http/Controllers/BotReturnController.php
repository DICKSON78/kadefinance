<?php

namespace App\Http\Controllers;

use App\Models\BotBank;
use App\Models\BotMsp2Return;
use App\Models\District;
use App\Models\Institution;
use App\Models\LoanProduct;
use App\Models\Sector;
use App\Services\PdfPaper;
use App\Services\Signings;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * BOT quarterly supervisory returns — the Bank of Tanzania "MSP2 Recommended
 * Reporting Tool" (MSP2_01 .. MSP2_10). Figures are captured as reported by the
 * institution per quarter and stored verbatim for the regulator (audit-faithful).
 */
class BotReturnController extends Controller
{
    /** Complaint particulars used by MSP2_06. */
    protected array $particulars = [
        'Interest Rate',
        'Agreement',
        'Repayment',
        'Loan Statement',
        'Loan Processing',
        'Others',
    ];

    /**
     * Field type: money = TZS, int = count, rate = % p.a.
     */
    public function reports(): array
    {
        return [
            [
                'id' => 'msp2_01',
                'order' => 1,
                'title' => 'MSP2_01 — Balance Sheet',
                'subtitle' => 'Balance Sheet as at the Quarter End',
                'kind' => 'single',
                'sections' => [
                    ['label' => 'A. CASH AND BANK BALANCES', 'fields' => [
                        ['cash_in_hand', 'Cash in Hand', 'money'],
                        ['non_agent_balances', 'Non-Agent Banking Balances', 'money'],
                        ['agent_balances', 'Agent-Banking Balances', 'money'],
                        ['mfsp_balances', 'Balances with Microfinance Service Providers', 'money'],
                        ['mno_float', 'MNOs Float Balances', 'money'],
                    ]],
                    ['label' => 'B. INVESTMENTS', 'fields' => [
                        ['treasury_bills', 'Treasury Bills', 'money'],
                        ['other_govt_sec', 'Other Government Securities', 'money'],
                        ['private_sec', 'Private Securities', 'money'],
                        ['interest_shareholder_borrowing', 'Interest – Borrowing from Shareholders', 'money'],
                        ['other_investments', 'Others', 'money'],
                        ['allowance_investments', 'Allowance for Probable Losses (Deduction)', 'money'],
                        ['equity_investment', 'Equity Investment', 'money'],
                        ['allowance_equity', 'Allowance for Probable Losses (Deduction)', 'money'],
                    ]],
                    ['label' => 'C. LOANS AND ADVANCES', 'fields' => [
                        ['loans_clients', 'Loans to Clients', 'money'],
                        ['loans_staff_related', 'Loans to Staff and Related Parties', 'money'],
                        ['loans_mfsp', 'Loans to other Microfinance Service Providers', 'money'],
                        ['accrued_interest_loans', 'Accrued Interest on Loans', 'money'],
                        ['allowance_loans', 'Allowances for Probable Losses (Deduction)', 'money'],
                    ]],
                    ['label' => 'D. OTHER ASSETS', 'fields' => [
                        ['ppe', 'Property, Plant and Equipment', 'money'],
                        ['accumulated_depreciation', 'Accumulated Depreciation (Deduction)', 'money'],
                        ['receivables', 'Receivables', 'money'],
                        ['prepaid', 'Prepaid Expenses', 'money'],
                        ['deferred_tax', 'Deferred Tax Assets', 'money'],
                        ['intangibles', 'Intangible Assets', 'money'],
                        ['misc_assets', 'Miscellaneous Assets', 'money'],
                        ['foreclosure_litigation', 'Foreclosure and Litigation Expenses', 'money'],
                        ['allowance_other_assets', 'Allowance for Probable Losses (Deduction)', 'money'],
                    ]],
                    ['label' => 'E. LIABILITIES', 'fields' => [
                        ['borrowings_banks_fi', 'Borrowings from Banks and Financial Institutions', 'money'],
                        ['borrowings_mfsp', 'Borrowings from Other Microfinance Service Providers', 'money'],
                        ['borrowings_shareholders', 'Borrowings from Shareholders', 'money'],
                        ['borrowings_debt_securities', 'Borrowings from the Public through Debt Securities', 'money'],
                        ['other_borrowings', 'Other Borrowings', 'money'],
                        ['cash_collateral', 'Cash Collateral / Loan Insurance Guarantees / Compulsory Savings', 'money'],
                        ['tax_payables', 'Tax Payables', 'money'],
                        ['dividend_payables', 'Dividend Payables', 'money'],
                        ['other_payables', 'Other Payables and Accruals', 'money'],
                    ]],
                    ['label' => 'F. SHAREHOLDERS’ FUNDS & RESERVES', 'fields' => [
                        ['paid_up_ordinary', 'Paid-up Ordinary Share Capital', 'money'],
                        ['paid_up_preference', 'Paid-up Preference Shares', 'money'],
                        ['capital_grants', 'Capital Grants', 'money'],
                        ['donations', 'Donations', 'money'],
                        ['share_premium', 'Share Premium', 'money'],
                        ['general_reserves', 'General Reserves', 'money'],
                        ['retained_earnings', 'Retained Earnings', 'money'],
                        ['profit_loss', 'Profit / Loss', 'money'],
                        ['other_reserves', 'Other Reserves', 'money'],
                    ]],
                ],
            ],
            [
                'id' => 'msp2_02',
                'order' => 2,
                'title' => 'MSP2_02 — Income & Expense',
                'subtitle' => 'Statement of Income and Expense for the Quarter',
                'kind' => 'single',
                'sections' => [
                    ['label' => 'A. INTEREST INCOME', 'fields' => [
                        ['interest_loans_clients', 'Interest – Loans to Clients', 'money'],
                        ['interest_loans_mfsp', 'Interest – Loans to Microfinance Service Providers', 'money'],
                        ['interest_govt_sec', 'Interest – Investments in Govt Securities', 'money'],
                        ['interest_bank_deposits', 'Interest – Bank Deposits', 'money'],
                        ['interest_others_income', 'Interest – Others', 'money'],
                    ]],
                    ['label' => 'B. INTEREST EXPENSE', 'fields' => [
                        ['interest_borrowings_banks', 'Interest – Borrowings from Banks and Financial Institutions in Tanzania', 'money'],
                        ['interest_borrowings_mfsp', 'Interest – Borrowing from Microfinance Service Providers in Tanzania', 'money'],
                        ['interest_borrowings_abroad', 'Interest – Borrowings from Abroad', 'money'],
                        ['interest_borrowings_shareholders', 'Interest – Borrowing from Shareholders', 'money'],
                        ['interest_others_expense', 'Interest – Others', 'money'],
                    ]],
                    ['label' => 'C. OTHER OPERATING INCOME', 'fields' => [
                        ['commissions', 'Commissions', 'money'],
                        ['fees', 'Fees', 'money'],
                        ['rental_income', 'Rental Income on Premises', 'money'],
                        ['dividends', 'Dividends on Equity Investment', 'money'],
                        ['recovery_charged_off', 'Income from Recovery of Charged-off Assets and Acquired Assets', 'money'],
                        ['other_income', 'Other Income', 'money'],
                    ]],
                    ['label' => 'D. OPERATING EXPENSES', 'fields' => [
                        ['management_salaries', "Management's Salaries and Benefits", 'money'],
                        ['employee_salaries', "Employees' Salaries and Benefits", 'money'],
                        ['wages', 'Wages', 'money'],
                        ['pensions', 'Pensions Contributions', 'money'],
                        ['sdl', 'Skills and Development Levy', 'money'],
                        ['interest_shareholder_expense', 'Interest – Borrowing from Shareholders', 'money'],
                        ['rental_expense', 'Rental Expense on Premises and Equipment', 'money'],
                        ['depreciation', 'Depreciation – Premises and Equipment', 'money'],
                        ['amortization', 'Amortization – Leasehold Rights and Equipments', 'money'],
                        ['foreclosure_expense', 'Foreclosure and Litigation Expenses', 'money'],
                        ['management_fees', 'Management Fees', 'money'],
                        ['audit_fees', "Auditors' Fees", 'money'],
                        ['taxes', 'Taxes', 'money'],
                        ['licence_fees', 'License Fees', 'money'],
                        ['insurance', 'Insurance', 'money'],
                        ['utilities', 'Utilities Expenses', 'money'],
                        ['other_non_interest', 'Other Non-Interest Expenses', 'money'],
                    ]],
                ],
            ],
            [
                'id' => 'msp2_03',
                'order' => 3,
                'title' => 'MSP2_03 — Sectoral Classification',
                'subtitle' => 'Sectoral Classification of Microfinance Loans',
                'kind' => 'rows',
                'refType' => 'sector',
                'reference' => fn () => Sector::orderBy('name')->get(['id', 'name']),
                'label' => 'Sector',
                'sections' => [
                    ['label' => 'LOANS BY SECTOR AS AT QUARTER END', 'fields' => [
                        ['borrowers', 'Number of Borrowers', 'int'],
                        ['total', 'Total Outstanding', 'money'],
                        ['current', 'Current Amount', 'money'],
                        ['esm', 'Past Due – Especially Mentioned', 'money'],
                        ['substandard', 'Past Due – Substandard', 'money'],
                        ['doubtful', 'Past Due – Doubtful', 'money'],
                        ['loss', 'Past Due – Loss', 'money'],
                        ['written_off', 'Amount Written-off during the Quarter', 'money'],
                    ]],
                ],
            ],
            [
                'id' => 'msp2_04',
                'order' => 4,
                'title' => 'MSP2_04 — Interest Rate Structure',
                'subtitle' => 'Interest Rates Structure for Microfinance Loans',
                'kind' => 'rows',
                'refType' => 'loan_product',
                'reference' => fn () => LoanProduct::where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'label' => 'Type of Microfinance Loan',
                'sections' => [
                    ['label' => 'LOANS BY PRODUCT', 'fields' => [
                        ['borrowers', 'Number of Borrowers', 'int'],
                        ['outstanding', 'Outstanding Loan Amount', 'money'],
                        ['weighted_avg', 'Weighted Average Interest Rate – Straight Line Amortization (% p.a.)', 'rate'],
                        ['nominal_sl_low', 'Nominal Rate (% p.a.) Straight Line – Lowest', 'rate'],
                        ['nominal_sl_high', 'Nominal Rate (% p.a.) Straight Line – Highest', 'rate'],
                        ['nominal_rb_low', 'Nominal Rate (% p.a.) Reducing Balance – Lowest', 'rate'],
                        ['nominal_rb_high', 'Nominal Rate (% p.a.) Reducing Balance – Highest', 'rate'],
                    ]],
                ],
            ],
            [
                'id' => 'msp2_05',
                'order' => 5,
                'title' => 'MSP2_05 — Liquid Assets',
                'subtitle' => 'Computation of Liquid Assets for the Quarter',
                'kind' => 'single',
                'sections' => [
                    ['label' => 'LIQUID ASSETS', 'fields' => [
                        ['cash_in_hand', 'Cash in Hand', 'money'],
                        ['bank_balances', 'Balances with Banks and Financial Institutions', 'money'],
                        ['mfsp_balances', 'Balances with Microfinance Service Providers', 'money'],
                        ['mno_float', 'MNOs Float Cash Balances', 'money'],
                        ['treasury_bills', 'Treasury Bills (Unencumbered)', 'money'],
                        ['govt_sec_1yr', 'Government Securities with Residual Maturity ≤ 1 Year (Unencumbered)', 'money'],
                        ['private_sec_1yr', 'Private Securities with Residual Maturity ≤ 1 Year (Unencumbered)', 'money'],
                        ['other_liquid_12m', 'Other Liquid Assets Maturing within 12 Months', 'money'],
                    ]],
                ],
            ],
            [
                'id' => 'msp2_06',
                'order' => 6,
                'title' => 'MSP2_06 — Complaint Report',
                'subtitle' => 'Complaint Report for the Quarter',
                'kind' => 'rows',
                'refType' => 'complaint_particular',
                'reference' => fn () => array_map(fn ($name, $i) => [
                    'id' => $i + 1, 'name' => $name,
                ], $this->particulars, array_keys($this->particulars)),
                'label' => 'Particulars',
                'sections' => [
                    ['label' => 'CONSUMER COMPLAINTS BY PARTICULAR', 'fields' => [
                        ['number_total', 'Number (Total)', 'int'],
                        ['amount', 'Amount (TZS)', 'money'],
                        ['interest_rate', 'Complaints on Interest Rate', 'int'],
                        ['agreement', 'Complaints on Agreement', 'int'],
                        ['repayment', 'Complaints on Repayment', 'int'],
                        ['loan_statement', 'Complaints on Loan Statement', 'int'],
                        ['loan_processing', 'Complaints on Loan Processing', 'int'],
                        ['others', 'Other Complaints', 'int'],
                    ]],
                ],
            ],
            [
                'id' => 'msp2_07',
                'order' => 7,
                'title' => 'MSP2_07 — Deposits & Borrowings',
                'subtitle' => 'Deposits and Borrowings from Banks and Financial Institutions for the Quarter',
                'kind' => 'rows',
                'refType' => 'bank',
                'reference' => fn () => BotBank::active()->orderBy('sort_order')->get(['id', 'name']),
                'label' => 'Bank or Financial Institution',
                'sections' => [
                    ['label' => 'BALANCES WITH BANKS AND FINANCIAL INSTITUTIONS', 'fields' => [
                        ['deposit_tzs', 'Deposits – TZS', 'money'],
                        ['deposit_fx', 'Deposits – Foreign Currency (TZS equivalent)', 'money'],
                        ['borrow_tzs', 'Borrowings – TZS', 'money'],
                        ['borrow_fx', 'Borrowings – Foreign Currency (TZS equivalent)', 'money'],
                    ]],
                ],
            ],
            [
                'id' => 'msp2_08',
                'order' => 8,
                'title' => 'MSP2_08 — Agent-Banking Balances',
                'subtitle' => 'Agent Banking Balances in Banks and Financial Institutions for the Quarter',
                'kind' => 'rows',
                'refType' => 'bank',
                'reference' => fn () => BotBank::active()->orderBy('sort_order')->get(['id', 'name']),
                'label' => 'Bank or Financial Institution',
                'sections' => [
                    ['label' => 'AGENT-BANKING BALANCES', 'fields' => [
                        ['balance', 'Balance (TZS)', 'money'],
                    ]],
                ],
            ],
            [
                'id' => 'msp2_09',
                'order' => 9,
                'title' => 'MSP2_09 — Loans Disbursed',
                'subtitle' => 'Loans Disbursed during the Quarter',
                'kind' => 'rows',
                'refType' => 'sector',
                'reference' => fn () => Sector::orderBy('name')->get(['id', 'name']),
                'label' => 'Sector',
                'sections' => [
                    ['label' => 'LOANS DISBURSED BY SECTOR', 'fields' => [
                        ['female_number', 'Loans Disbursed to Female (Number)', 'int'],
                        ['female_amount', 'Loans Disbursed to Female (Amount TZS)', 'money'],
                        ['male_number', 'Loans Disbursed to Male (Number)', 'int'],
                        ['male_amount', 'Loans Disbursed to Male (Amount TZS)', 'money'],
                    ]],
                ],
            ],
            [
                'id' => 'msp2_10',
                'order' => 10,
                'title' => 'MSP2_10 — Geographic Distribution',
                'subtitle' => 'Geographic Distribution of Branches, Employees and Loans by Age for the Quarter',
                'kind' => 'rows',
                'refType' => 'district',
                'reference' => fn () => District::with('region')->where('is_listed', true)->orderBy('name')->get(['id', 'name', 'region_id']),
                'label' => 'Region / District',
                'sections' => [
                    ['label' => 'BRANCHES, EMPLOYEES AND LOANS BY AGE & GENDER', 'fields' => [
                        ['branches', 'Number of Branches', 'int'],
                        ['employees', 'Number of Employees', 'int'],
                        ['compulsory_savings', 'Compulsory Savings (TZS)', 'money'],
                        ['borrowers_upto35_f', 'Borrowers ≤ 35 Years – Female', 'int'],
                        ['borrowers_upto35_m', 'Borrowers ≤ 35 Years – Male', 'int'],
                        ['borrowers_above35_f', 'Borrowers Above 35 Years – Female', 'int'],
                        ['borrowers_above35_m', 'Borrowers Above 35 Years – Male', 'int'],
                        ['loans_upto35_f', 'Loans ≤ 35 Years – Female', 'int'],
                        ['loans_upto35_m', 'Loans ≤ 35 Years – Male', 'int'],
                        ['loans_above35_f', 'Loans Above 35 Years – Female', 'int'],
                        ['loans_above35_m', 'Loans Above 35 Years – Male', 'int'],
                        ['outstanding_upto35_f', 'Outstanding Loans ≤ 35 Years – Female (TZS)', 'money'],
                        ['outstanding_upto35_m', 'Outstanding Loans ≤ 35 Years – Male (TZS)', 'money'],
                        ['outstanding_above35_f', 'Outstanding Loans Above 35 Years – Female (TZS)', 'money'],
                        ['outstanding_above35_m', 'Outstanding Loans Above 35 Years – Male (TZS)', 'money'],
                    ]],
                ],
            ],
        ];
    }

    public function report(string $id): ?array
    {
        foreach ($this->reports() as $r) {
            if ($r['id'] === $id) {
                return $r;
            }
        }

        return null;
    }

    /* ------------------------------------------------------------------ */

    public function index(Request $request)
    {
        $institution = $this->institution();
        if (! $institution) {
            return redirect()->route('compliance.index')->with('error', 'BOT returns require an institution profile.');
        }

        $year = (int) $request->input('year', now()->year);
        $quarter = (int) $request->input('quarter', now()->quarter);

        $botReturn = BotMsp2Return::firstOrCreate(
            ['institution_id' => $institution->id, 'year' => $year, 'quarter' => $quarter],
            ['status' => 'draft']
        );
        $botReturn->load('entries');

        $stats = [];
        $flattened = collect($this->reports());
        foreach ($flattened as $schema) {
            $entries = $botReturn->entries->where('report', $schema['id']);
            $complete = 0;
            if ($schema['kind'] === 'single') {
                $entry = $entries->first();
                $complete = $entry && $this->isFilled($entry->data, $this->fields($schema)) ? 1 : 0;
            } else {
                $complete = count(array_filter($entries->toArray(), fn ($e) => $this->isFilled($e['data'], $this->fields($schema))));
            }
            $stats[$schema['id']] = [
                'schema' => $schema,
                'filled' => $complete,
                'entries' => $entries->count(),
                'done' => $schema['kind'] === 'single' ? (bool) $complete : $complete > 0,
            ];
        }

        return view('compliance.bot.index', [
            'institution' => $institution,
            'botReturn' => $botReturn,
            'stats' => $stats,
            'year' => $year,
            'quarter' => $quarter,
            'canSubmit' => Auth::user()?->isAdministrator(),
            'signing' => app(Signings::class)->state('bot', $botReturn, $request->user()),
            ...self::preview($institution),
        ]);
    }

    /**
     * A return opens as a PDF where the plan has them, and as a page to print where it does not.
     *
     * @return array{paperKind: string, paperView: array<string, string>}
     */
    private static function preview(Institution $institution): array
    {
        return $institution->isFeatureEnabled('pdf_reports') ? ['paperKind' => 'pdf', 'paperView' => ['view' => 'pdf']] : ['paperKind' => 'page', 'paperView' => []];
    }

    public function editor(Request $request, string $report)
    {
        $schema = $this->report($report);
        abort_unless($schema, 404);

        $institution = $this->institution();
        abort_unless($institution, 403);

        $year = (int) $request->input('year', now()->year);
        $quarter = (int) $request->input('quarter', now()->quarter);

        $botReturn = BotMsp2Return::firstOrCreate(
            ['institution_id' => $institution->id, 'year' => $year, 'quarter' => $quarter],
            ['status' => 'draft']
        );
        $botReturn->load('entries');

        if ($botReturn->isSubmitted()) {
            return redirect()->route('compliance.bot.index', ['year' => $year, 'quarter' => $quarter])
                ->with('error', 'This return has been submitted and is locked. Use Reopen to edit it.');
        }

        $refsByReport = [];
        foreach ($this->reports() as $r) {
            if (($r['kind'] ?? null) === 'rows') {
                $refsByReport[$r['id']] = $this->referenceList($r);
            }
        }

        return view('compliance.bot.editor', [
            'institution' => $institution,
            'botReturn' => $botReturn,
            'schema' => $schema,
            'report' => $report,
            'schemaList' => $this->reports(),
            'entriesByReport' => $botReturn->entriesByReport(),
            'referencesByReport' => $refsByReport,
            'districts' => District::with('region')->where('is_listed', true)->orderBy('name')->get(['id', 'name', 'region_id']),
            'canSubmit' => Auth::user()?->isAdministrator(),
            'signing' => app(Signings::class)->state('bot', $botReturn, $request->user()),
            ...self::preview($institution),
            'year' => $year,
            'quarter' => $quarter,
        ]);
    }

    /**
     * Persist one report's figures. Returns to the editor on the same report tab.
     */
    public function save(Request $request, string $report)
    {
        $schema = $this->report($report);
        abort_unless($schema, 404);

        $botReturn = $this->returnFor($request);
        abort_unless($botReturn, 403);
        abort_if($botReturn->isSubmitted(), 403, 'Return already submitted.');

        $data = $request->input('data', []);
        $fields = $this->fields($schema);
        $labels = collect($this->referenceList($schema))
            ->mapWithKeys(fn ($r) => [$r['id'] => (string) ($r['name'] ?? '')])
            ->all();

        if ($schema['kind'] === 'single') {
            $values = $this->pickValues($data, $fields);
            $entry = $botReturn->entries()->firstOrNew(['report' => $report]);
            $entry->data = array_merge($entry->data ?? [], $values);
            $entry->save();
        } elseif ($report === 'msp2_07') {
            $this->saveDepositsBorrowings($botReturn, $data);
        } elseif ($report === 'msp2_10' && isset($data['new']) && is_array($data['new'])) {
            $newDistrictId = $this->clean($data['new']['district_id'] ?? null);
            if ($newDistrictId !== null && ctype_digit($newDistrictId)) {
                $data['district_'.$newDistrictId] = array_merge($data['new'], ['district_id' => null]);
                $data['new'] = [];
                unset($data['district_'.$newDistrictId]['district_id']);
            } else {
                $data['new'] = [];
            }
            foreach ($data as $key => $row) {
                if (! is_array($row) || $key === 'new') {
                    continue;
                }
                $this->saveReferenceRow($botReturn, $schema, $fields, $labels, $key, $row);
            }
        } else {
            foreach ($data as $key => $row) {
                if (! is_array($row)) {
                    continue;
                }
                $this->saveReferenceRow($botReturn, $schema, $fields, $labels, $key, $row);
            }
        }

        return redirect()->route('compliance.bot.editor', [
            'report' => $report, 'year' => $botReturn->year, 'quarter' => $botReturn->quarter,
        ])->with('success', $schema['title'].' saved.');
    }

    protected function saveReferenceRow(BotMsp2Return $botReturn, array $schema, array $fields, array $labels, string $key, array $row): void
    {
        $refType = $schema['refType'];
        $refId = $this->keyId($key);
        if ($refId === null) {
            return;
        }
        $values = $this->pickValues($row, $fields);
        if ($this->isEmptyArray($values)) {
            $botReturn->entries()->where('report', $schema['id'])
                ->where('reference_type', $refType)->where('reference_id', $refId)->delete();

            return;
        }
        $label = (string) ($labels[$refId] ?? '');
        $entry = $botReturn->entries()->firstOrNew([
            'report' => $schema['id'], 'reference_type' => $refType, 'reference_id' => $refId,
        ]);
        $entry->reference_label = $label;
        $entry->data = array_merge($entry->data ?? [], $values);
        $entry->save();
    }

    protected function saveDepositsBorrowings(BotMsp2Return $botReturn, array $data): void
    {
        $banks = BotBank::active()->orderBy('sort_order')->get();
        $combos = [
            'deposit_tzs' => ['Deposit', 'TZS'],
            'deposit_fx' => ['Deposit', 'OTHERS'],
            'borrow_tzs' => ['Borrowing', 'TZS'],
            'borrow_fx' => ['Borrowing', 'OTHERS'],
        ];

        foreach ($data as $key => $row) {
            $bankId = $this->keyId($key);
            $bank = $banks->firstWhere('id', $bankId);
            if (! $bank || ! is_array($row)) {
                continue;
            }

            foreach ($combos as $field => [$type, $currency]) {
                $v = $this->clean($row[$field] ?? null);
                $existing = $botReturn->entries()
                    ->where('report', 'msp2_07')
                    ->where('reference_type', 'bank')
                    ->where('reference_id', $bankId)
                    ->get()
                    ->first(fn ($e) => ($e->data['transaction_type'] ?? null) === $type && ($e->data['currency'] ?? null) === $currency);

                if ($v === null || $v === '') {
                    if ($existing) {
                        $existing->delete();
                    }

                    continue;
                }

                if ($existing) {
                    $existing->data = array_merge($existing->data, ['amount' => (float) $v]);
                    $existing->save();
                } else {
                    $botReturn->entries()->create([
                        'report' => 'msp2_07', 'reference_type' => 'bank', 'reference_id' => $bankId,
                        'reference_label' => $bank->name,
                        'data' => ['transaction_type' => $type, 'currency' => $currency, 'amount' => (float) $v],
                    ]);
                }
            }
        }
    }

    public function print(Request $request, string $report)
    {
        $schema = $this->report($report);
        abort_unless($schema, 404);

        $botReturn = $this->returnFor($request);
        abort_unless($botReturn, 404);

        $botReturn->load('entries');
        $entries = $botReturn->entries->where('report', $report)->values();

        $data = [
            'institution' => $this->institution(),
            'botReturn' => $botReturn,
            'schema' => $schema,
            'entries' => $entries,
            'request' => $request,
            'signing' => app(Signings::class)->finished('bot', $botReturn),
        ];

        if ($request->query('view') === 'pdf') {
            $this->ensurePlanIncludes('pdf_reports', 'PDF returns');
            // A return with many columns lies on its side.
            $wide = $schema['kind'] !== 'single' && collect($schema['sections'])->sum(fn (array $section): int => count($section['fields'])) > 5;

            return PdfPaper::show('compliance.bot.return_pdf', $data + ['wide' => $wide], strtoupper($report).'_'.$botReturn->quarterLabel().'.pdf', $wide ? 'landscape' : 'portrait');
        }

        return view('compliance.bot.print', $data);
    }

    public function submit(Request $request, BotMsp2Return $botReturn)
    {
        $this->authorizeDirector();
        if (app(Signings::class)->isOn('bot')) {
            return back()->withErrors(['general' => 'Returns are signed here. The last signature submits them.']);
        }

        if (! $botReturn->isSubmitted()) {
            $botReturn->update([
                'status' => 'submitted',
                'submitted_by' => Auth::id(),
                'submitted_at' => now(),
            ]);
        }

        return redirect()->route('compliance.bot.index', ['year' => $botReturn->year, 'quarter' => $botReturn->quarter])
            ->with('success', 'BOT return '.$botReturn->quarterLabel().' submitted.');
    }

    public function reopen(Request $request, BotMsp2Return $botReturn)
    {
        $this->authorizeDirector();

        $botReturn->update(['status' => 'draft', 'submitted_by' => null, 'submitted_at' => null]);
        app(Signings::class)->void('bot', $botReturn, 'Opened again', $request->user());

        return redirect()->route('compliance.bot.index', ['year' => $botReturn->year, 'quarter' => $botReturn->quarter])
            ->with('success', 'BOT return '.$botReturn->quarterLabel().' reopened for editing.');
    }

    /* ------------------------------------------------------------------ */
    /*  Helpers */
    /* ------------------------------------------------------------------ */

    protected function institution()
    {
        return Tenant::institution() ?? (Auth::user() ? Auth::user()->institution : null);
    }

    protected function authorizeDirector(): void
    {
        abort_unless(Auth::user()?->isAdministrator(), 403, 'Only an administrator or director may submit BOT returns.');
    }

    protected function returnFor(Request $request): ?BotMsp2Return
    {
        $institution = $this->institution();
        if (! $institution) {
            return null;
        }
        $year = (int) $request->input('year', now()->year);
        $quarter = (int) $request->input('quarter', now()->quarter);

        return BotMsp2Return::firstOrCreate(
            ['institution_id' => $institution->id, 'year' => $year, 'quarter' => $quarter],
            ['status' => 'draft']
        );
    }

    protected function fields(array $schema): array
    {
        $fields = [];
        foreach ($schema['sections'] as $section) {
            foreach ($section['fields'] as [$key, $label, $type]) {
                $fields[$key] = ['label' => $label, 'type' => $type];
            }
        }

        return $fields;
    }

    protected function pickValues(array $input, array $fields): array
    {
        $values = [];
        foreach (array_keys($fields) as $key) {
            $v = $this->clean($input[$key] ?? null);
            if ($v === null || $v === '') {
                continue;
            }
            $values[$key] = (float) $v;
        }

        return $values;
    }

    protected function clean($value): ?string
    {
        if (is_array($value) || $value === null || trim((string) $value) === '') {
            return null;
        }

        return trim((string) $value);
    }

    protected function isEmptyArray(array $values): bool
    {
        return count($values) === 0;
    }

    protected function isFilled(?array $data, array $fields): bool
    {
        if (! $data) {
            return false;
        }
        foreach (array_keys($fields) as $key) {
            if (isset($data[$key]) && (float) $data[$key] != 0) {
                return true;
            }
        }

        return false;
    }

    protected function keyId(string $key): ?int
    {
        $pos = strrpos($key, '_');
        if ($pos === false) {
            return null;
        }
        $id = substr($key, $pos + 1);

        return ctype_digit($id) ? (int) $id : null;
    }

    protected function referenceList(array $schema): array
    {
        if (($schema['kind'] ?? null) !== 'rows') {
            return [];
        }
        $refs = ($schema['reference'])();

        return collect($refs)->map(function ($r) {
            if (! is_array($r) && $r instanceof District) {
                return ['id' => $r->id, 'name' => $r->name, 'region' => $r->region?->name ?? ''];
            }
            if (is_object($r)) {
                return ['id' => $r->id, 'name' => $r->name, 'region' => $r->region?->name ?? ''];
            }

            return (array) $r;
        })->values()->all();
    }

    public function formatValue(?float $v, string $type): string
    {
        if ($v === null) {
            return '0';
        }

        return match ($type) {
            'rate' => rtrim(rtrim(number_format($v, 2), '0'), '.').'%',
            'int' => number_format($v, 0),
            default => number_format($v, 2),
        };
    }
}
