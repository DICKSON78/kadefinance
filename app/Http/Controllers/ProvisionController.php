<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\Loan;
use App\Models\LoanProvision;
use App\Models\ProvisioningRule;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ProvisionController extends Controller
{
    public function index(Request $request)
    {
        $rules = ProvisioningRule::orderBy('min_par_days')->get();
        $activeRules = $rules->where('is_active', true)->values();

        $historyQuery = LoanProvision::with(['loan.client', 'rule'])
            ->where('status', 'Active');

        if ($request->filled('date')) {
            $historyQuery->whereDate('provision_date', $request->date);
        }

        $history = $historyQuery->orderByDesc('provision_date')->orderByDesc('id')->paginate(25)->withQueryString();
        $dates = LoanProvision::where('status', 'Active')->orderByDesc('provision_date')->pluck('provision_date')->unique();

        $preview = session('provision_preview');
        $previewLoans = Loan::with('client')->whereIn('id', array_column($preview['provisions'] ?? [], 'loan_id'))->get()->keyBy('id');
        $held = (float) JournalEntryLine::whereHas('coa', fn ($account) => $account->where('code', '1510'))
            ->whereHas('journal', fn ($journal) => $journal->where('status', 'Posted'))->sum(DB::raw('credit - debit'));

        return view('accounting.provisions', compact('rules', 'activeRules', 'history', 'dates', 'preview', 'previewLoans', 'held'));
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

    public function rules_save(Request $request)
    {
        $data = $request->validate([
            'id' => ['nullable', Tenant::exists('provisioning_rules')],
            'name' => ['required', 'string', 'max:255'],
            'min_par_days' => ['required', 'integer', 'min:0'],
            'max_par_days' => ['nullable', 'integer', 'gte:min_par_days'],
            'provision_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $institution = Tenant::institution();
        $payload = [
            'name' => $data['name'],
            'min_par_days' => $data['min_par_days'],
            'max_par_days' => $data['max_par_days'] ?? null,
            'provision_percentage' => $data['provision_percentage'],
            'description' => $data['description'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ];

        if (! empty($data['id'])) {
            ProvisioningRule::findOrFail($data['id'])->update($payload);
        } else {
            $payload = array_merge($payload, [
                'institution_id' => $institution?->id,
                'created_by' => Auth::id(),
            ]);
            ProvisioningRule::create($payload);
        }

        return redirect()->route('accounting.provisions')->with('success', 'Provisioning rule saved.');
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
        $rules = ProvisioningRule::where('is_active', true)->orderBy('min_par_days')->get();
        if ($rules->isEmpty()) {
            return ['status' => false, 'error' => 'No provisioning rules defined.'];
        }

        // A loan is past due in its entirety once one installment is late (GN 679 of 2019,
        // reg. 44), and loans that are current carry a provision too (reg. 45).
        $loans = Loan::whereIn('status', ['Disbursed', 'Active'])->with('schedules')->get();

        $provisions = [];
        $totalProvision = 0;

        foreach ($loans as $loan) {
            $unpaid = $loan->schedules->where('status', '!=', 'Written_Off')->reject(fn ($schedule) => $schedule->isFullyPaid());
            $outstanding = round($unpaid->sum(fn ($schedule) => $schedule->principal - $schedule->paid_principal), 2);
            $earliestDue = $unpaid->whereNotNull('due_date')->min('due_date');
            $dpd = $earliestDue ? max(0, (int) $earliestDue->diffInDays(Carbon::parse($asOfDate), false)) : 0;

            $appliedRule = $rules->first(fn ($rule) => $dpd >= (int) $rule->min_par_days
                && ($rule->max_par_days === null || $dpd <= (int) $rule->max_par_days)
            );

            if (! $appliedRule) {
                continue;
            }

            $provisionAmount = round($outstanding * $appliedRule->provision_percentage / 100, 2);
            if ($provisionAmount <= 0) {
                continue;
            }

            $provisions[] = [
                'loan_id' => $loan->id,
                'provisioning_rule_id' => $appliedRule->id,
                'outstanding_principal' => $outstanding,
                'provision_amount' => $provisionAmount,
                'provision_date' => $asOfDate,
                'branch_id' => $loan->branch_id,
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
}
