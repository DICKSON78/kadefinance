<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\InstitutionSetting;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\Loan;
use App\Models\LoanProvision;
use App\Models\ProvisioningRule;
use App\Services\CreditLoss;
use App\Services\LoanBook;
use App\Services\LoanClasses;
use App\Support\AppSetup;
use App\Support\Provisioning;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProvisionController extends Controller
{
    public function index(Request $request)
    {
        $rules = ProvisioningRule::orderBy('min_par_days')->get();
        $activeRules = $rules->where('is_active', true)->values();
        $earlierRules = $rules->where('is_active', false)->sortByDesc('updated_at')->values();

        $historyQuery = LoanProvision::with(['loan.client', 'rule'])
            ->where('status', 'Active');

        if ($request->filled('date')) {
            $historyQuery->whereDate('provision_date', $request->date);
        }

        $history = $historyQuery->orderByDesc('provision_date')->orderByDesc('id')->listing();
        $dates = LoanProvision::where('status', 'Active')->orderByDesc('provision_date')->pluck('provision_date')->unique();

        $preview = session('provision_preview');
        $previewLoans = Loan::with('client')->whereIn('id', array_column($preview['provisions'] ?? [], 'loan_id'))->get()->keyBy('id');
        $held = (float) JournalEntryLine::whereHas('coa', fn ($account) => $account->where('code', '1510'))
            ->whereHas('journal', fn ($journal) => $journal->where('status', 'Posted'))->sum(DB::raw('credit - debit'));

        $institution = Tenant::institution();
        $ecl = $institution !== null && CreditLoss::isOn($institution->id);
        $settings = $institution ? CreditLoss::settings($institution) : null;
        $lowest = Provisioning::schedule($institution?->mfi_tier);
        $tierName = Provisioning::nameOf($institution?->mfi_tier);
        $ranges = old('ranges') ?: array_map(fn (array $band): array => ['name' => $band['classification'], 'from' => $band['min'], 'rate' => round($band['rate'] * 100, 2), 'description' => $activeRules->firstWhere('id', $band['id'] ?? null)?->description ?? ''], Provisioning::rulesFor($activeRules, $institution?->mfi_tier));
        $perClient = app(LoanClasses::class)->perClient($institution?->id);
        $quarterEnd = today()->startOfQuarter()->subDay();
        $quarterDue = $ecl && ($dates->first() === null || $dates->first()->lt($quarterEnd)) ? $quarterEnd : null;

        return view('accounting.provisions', compact('rules', 'activeRules', 'history', 'dates', 'preview', 'previewLoans', 'held', 'ecl', 'settings', 'quarterDue', 'earlierRules', 'lowest', 'perClient', 'tierName', 'ranges'));
    }

    public function calculate(Request $request)
    {
        $request->validate(['as_of_date' => ['nullable', 'date', 'before_or_equal:today']]);
        $asOfDate = $request->filled('as_of_date') ? $request->as_of_date : today()->toDateString();

        $result = $this->calculateProvisions($asOfDate);

        if ($result['status']) {
            session(['provision_preview' => $result]);

            return back()->with('info', $result['loan_count'].' loans require provisioning. Total: TZS '.number_format($result['total_provision']).' as of '.$asOfDate.'.');
        }

        return back()->withErrors(['general' => $result['error']]);
    }

    public function post(Request $request)
    {
        $request->validate(['as_of_date' => ['nullable', 'date', 'before_or_equal:today']]);
        $asOfDate = $request->filled('as_of_date') ? $request->as_of_date : today()->toDateString();

        $result = $this->calculateProvisions($asOfDate);
        if (! $result['status']) {
            return back()->withErrors(['general' => $result['error']]);
        }

        $institution = Tenant::institution();
        $expenseCoa = Coa::where('code', '5500')->first();
        $allowanceCoa = Coa::where('code', '1510')->first();

        $posted = 0;
        DB::transaction(function () use (&$posted, $result, $asOfDate, $expenseCoa, $allowanceCoa, $institution) {
            $posted = 0;

            LoanProvision::where('provision_date', $asOfDate)->update(['status' => 'Reversed']);

            foreach ($result['provisions'] as $prov) {
                LoanProvision::create([
                    'loan_id' => $prov['loan_id'],
                    'provisioning_rule_id' => $prov['provisioning_rule_id'],
                    'outstanding_principal' => $prov['outstanding_principal'],
                    'provision_amount' => $prov['provision_amount'],
                    ...Arr::only($prov, ['method', 'stage', 'default_chance', 'loss_share']),
                    'provision_date' => $asOfDate,
                    'status' => 'Active',
                    'institution_id' => $institution?->id,
                    'branch_id' => $prov['branch_id'],
                    'created_by' => Auth::id(),
                ]);

                $posted++;
            }

            $this->adjustAllowance((float) $result['total_provision'], $asOfDate, $expenseCoa, $allowanceCoa, $institution?->id);

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username,
                'action' => 'POST',
                'entity_type' => 'LoanProvision',
                'entity_id' => null,
                'entity_code' => 'PROVISION',
                'summary' => 'Posted provisions: '.$posted.' loans, TZS '.number_format($result['total_provision']).' as of '.$asOfDate,
                'institution_id' => $institution?->id,
            ]);

            session()->forget('provision_preview');
            session()->flash('posted', $posted);
        });

        return redirect()->route('accounting.provisions')
            ->with('success', 'Provisions posted: '.$posted.' loans, total TZS '.number_format($result['total_provision']));
    }

    /** Percentages by days late, or the loss expected from the institution's own history. */
    public function method(Request $request): RedirectResponse
    {
        $institution = Tenant::institution();
        abort_unless($institution !== null, 404);
        $data = $request->validate([
            'method' => ['required', 'in:bands,ecl'], 'pd1' => ['required', 'numeric', 'between:0,100'], 'pd2' => ['required', 'numeric', 'between:0,100', 'gte:pd1'], 'lgd' => ['required', 'numeric', 'between:0,100'],
            'adjust' => ['nullable', 'numeric', 'between:-50,300'], 'reason' => ['nullable', 'string', 'max:500', Rule::requiredIf(fn () => (float) $request->input('adjust') !== 0.0)],
        ], [], ['pd1' => 'chance of default, stage 1', 'pd2' => 'chance of default, stage 2', 'lgd' => 'share lost', 'adjust' => 'change for what is ahead']);

        InstitutionSetting::setValue($institution->id, CreditLoss::METHOD, $data['method']);
        InstitutionSetting::setValue($institution->id, CreditLoss::SETTINGS, json_encode([
            'pd1' => (float) $data['pd1'], 'pd2' => (float) $data['pd2'], 'lgd' => (float) $data['lgd'], 'adjust' => (float) ($data['adjust'] ?? 0), 'reason' => $data['reason'] ?? null, 'floor' => $request->boolean('floor'),
        ]));
        AuditLog::record('UPDATE', $institution, 'PROVISION', 'Provisions are worked out by '.($data['method'] === 'ecl' ? 'expected credit loss (IFRS 9)' : 'days late'));
        session()->forget('provision_preview');

        return redirect()->route('accounting.provisions')->with('success', $data['method'] === 'ecl' ? 'Provisions follow the expected credit loss.' : 'Provisions follow the days late.');
    }

    /** All ranges at once, so that they always follow each other. */
    public function rules(Request $request, LoanClasses $classes): RedirectResponse
    {
        $institution = Tenant::institution();
        abort_unless($institution !== null, 404);
        $data = $request->validate([
            'ranges' => ['required', 'array', 'between:2,10'], 'ranges.*.name' => ['required', 'string', 'max:60'], 'ranges.*.from' => ['required', 'integer', 'between:0,3650'],
            'ranges.*.rate' => ['required', 'numeric', 'between:0,100'], 'ranges.*.description' => ['nullable', 'string', 'max:500'],
        ], [], ['ranges.*.name' => 'name', 'ranges.*.from' => 'first day', 'ranges.*.rate' => 'percentage', 'ranges.*.description' => 'note']);
        $rows = array_values($data['ranges']);
        $back = fn (): RedirectResponse => redirect()->to(route('accounting.provisions').'#rules');

        if ($problem = $classes->problem($rows, $institution->mfi_tier)) {
            return $back()->withInput()->withErrors(['ranges' => $problem]);
        }
        $classes->save($institution, $rows, $request->boolean('per_client'));
        session()->forget('provision_preview');

        return $back()->with('success', 'The ranges are saved. Provisions and returns use them now, and tonight each loan gets its class by them.');
    }

    /**
     * Bring the allowance account to the required total. Only the difference is an
     * expense (or a release); booking the full total each time would count it again.
     */
    private function adjustAllowance(float $required, string $asOfDate, ?Coa $expense, ?Coa $allowance, ?int $institutionId): void
    {
        if (! $expense || ! $allowance) {
            return;
        }

        $held = (float) JournalEntryLine::where('coa_id', $allowance->id)
            ->whereHas('journal', fn ($q) => $q->where('status', 'Posted')->whereDate('entry_date', '<=', $asOfDate))
            ->sum(DB::raw('credit - debit'));
        $change = round($required - $held, 2);

        if ($change == 0) {
            return;
        }

        $journal = JournalEntry::create([
            'journal_no' => 'JE-'.date('Y').'-'.str_pad((JournalEntry::withoutGlobalScopes()->max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT),
            'entry_date' => $asOfDate,
            'description' => 'Loan loss provision adjusted to TZS '.number_format($required, 2),
            'reference_type' => 'provision',
            'status' => 'Posted',
            'institution_id' => $institutionId,
            'created_by' => Auth::id(),
        ]);

        foreach ([[$expense, $change, 'Provision expense'], [$allowance, -$change, 'Provision allowance']] as [$coa, $amount, $memo]) {
            JournalEntryLine::create([
                'journal_id' => $journal->id,
                'coa_id' => $coa->id,
                'debit' => max(0, $amount),
                'credit' => max(0, -$amount),
                'memo' => $memo,
            ]);
        }
    }

    private function calculateProvisions(string $asOfDate)
    {
        $institution = Tenant::institution();
        $institution && AppSetup::provisioningRules($institution);
        $rules = ProvisioningRule::where('is_active', true)->orderBy('min_par_days')->get();
        if ($rules->isEmpty()) {
            return ['status' => false, 'error' => 'No provisioning rules defined.'];
        }

        // A loan is past due in its entirety once one installment is late (GN 679 of 2019,
        // reg. 44), and loans that are current carry a provision too (reg. 45).
        $bands = Provisioning::rulesFor($rules, null);
        if ($institution && CreditLoss::isOn($institution->id)) {
            return $this->expectedLosses($asOfDate, $bands);
        }
        $provisions = [];
        $totalProvision = 0;

        $classes = app(LoanClasses::class);
        $book = app(LoanBook::class)->at($asOfDate);
        $places = $classes->place($book, $bands, $asOfDate, $classes->perClient($institution?->id));
        foreach ($book as $position) {
            $band = $bands[$places[$position['loan']->id]];
            // The part of a lending partner is the partner's own risk.
            $principal = round($position['principal'] - $position['loan']->partnerPrincipal($position['principal']), 2);
            $provisionAmount = round($principal * $band['rate'], 2);
            if ($provisionAmount <= 0) {
                continue;
            }

            $provisions[] = [
                'loan_id' => $position['loan']->id,
                'provisioning_rule_id' => $band['id'],
                'outstanding_principal' => $principal,
                'provision_amount' => $provisionAmount,
                'provision_date' => $asOfDate,
                'branch_id' => $position['loan']->branch_id,
            ];
            $totalProvision += $provisionAmount;
        }

        return [
            'status' => true,
            'total_provision' => $totalProvision,
            'loan_count' => count($provisions),
            'provisions' => $provisions,
            'as_of_date' => $asOfDate,
        ];
    }

    /**
     * @param  list<array{classification: string, min: int, max: int|null, rate: float}>  $bands
     * @return array<string, mixed>
     */
    private function expectedLosses(string $asOfDate, array $bands): array
    {
        $result = app(CreditLoss::class)->calculate($asOfDate, $bands);
        $provisions = collect($result['rows'])->filter(fn (array $row) => $row['amount'] > 0)->map(fn (array $row): array => [
            'loan_id' => $row['loan']->id, 'provisioning_rule_id' => null, 'outstanding_principal' => $row['owed'], 'provision_amount' => $row['amount'], 'provision_date' => $asOfDate, 'branch_id' => $row['loan']->branch_id,
            'method' => 'ecl', 'stage' => $row['stage'], 'default_chance' => round($row['chance'], 4), 'loss_share' => round($row['share'], 4), 'at_minimum' => $row['lowest'] > $row['expected'],
        ])->values()->all();

        return [
            'status' => true, 'total_provision' => round(array_sum(array_column($provisions, 'provision_amount')), 2), 'loan_count' => count($provisions), 'provisions' => $provisions, 'as_of_date' => $asOfDate,
            'ecl' => [
                'expected' => round(array_sum(array_column($result['rows'], 'expected')), 2), 'lowest' => round(array_sum(array_column($result['rows'], 'lowest')), 2), 'used' => $result['used'], 'history' => $result['history'], 'settings' => $result['settings'],
                'stages' => collect($result['rows'])->groupBy('stage')->map(fn ($rows) => ['loans' => $rows->count(), 'owed' => $rows->sum('owed'), 'amount' => $rows->sum('amount')])->all(),
            ],
        ];
    }
}
