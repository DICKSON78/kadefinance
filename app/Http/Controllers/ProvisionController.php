<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\Loan;
use App\Models\LoanProvision;
use App\Models\ProvisioningRule;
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

        $historyQuery = LoanProvision::with(['loan', 'rule'])
            ->where('status', 'Active');

        if ($request->filled('date')) {
            $historyQuery->where('provision_date', $request->date);
        }

        $history = $historyQuery->orderByDesc('provision_date')->orderByDesc('id')->paginate(25)->withQueryString();
        $dates = LoanProvision::where('status', 'Active')->orderByDesc('provision_date')->pluck('provision_date')->unique();

        $preview = session('provision_preview');

        return view('accounting.provisions', compact('rules', 'activeRules', 'history', 'dates', 'preview'));
    }

    public function calculate(Request $request)
    {
        $asOfDate = $request->filled('as_of_date') ? $request->as_of_date : today()->toDateString();

        $result = $this->calculateProvisions($asOfDate);

        if ($result['status']) {
            session(['provision_preview' => $result]);
            return back()->with('info', $result['loan_count'] . ' loans require provisioning. Total: TZS ' . number_format($result['total_provision']) . ' as of ' . $asOfDate . '.');
        }

        return back()->withErrors(['general' => $result['error']]);
    }

    public function post(Request $request)
    {
        $asOfDate = $request->filled('as_of_date') ? $request->as_of_date : today()->toDateString();

        $result = $this->calculateProvisions($asOfDate);
        if (!$result['status']) {
            return back()->withErrors(['general' => $result['error']]);
        }

        if (empty($result['provisions'])) {
            return back()->with('info', 'No loans require provisioning as of ' . $asOfDate . '.');
        }

        $institution = \App\Support\Tenant::institution();
        $expenseCoa = Coa::where('code', '5500')->first();
        $allowanceCoa = Coa::where('code', '1510')->first();

        $posted = 0;
        DB::transaction(function () use (&$posted, $result, $asOfDate, $expenseCoa, $allowanceCoa, $institution) {
            $posted = 0;

            LoanProvision::where('provision_date', $asOfDate)->update(['status' => 'Reversed']);

            foreach ($result['provisions'] as $prov) {
                $provision = LoanProvision::create([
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

                if ($expenseCoa && $allowanceCoa) {
                    $journal = JournalEntry::create([
                        'journal_no' => 'JE-' . date('Y') . '-' . str_pad((JournalEntry::max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT),
                        'entry_date' => $asOfDate,
                        'description' => 'Loan loss provision - loan #' . $prov['loan_id'],
                        'reference_type' => 'provision',
                        'reference_id' => $provision->id,
                        'status' => 'Posted',
                        'institution_id' => $institution?->id,
                        'branch_id' => $prov['branch_id'],
                        'created_by' => Auth::id(),
                    ]);

                    JournalEntryLine::create([
                        'journal_id' => $journal->id,
                        'coa_id' => $expenseCoa->id,
                        'debit' => $prov['provision_amount'],
                        'credit' => 0,
                        'memo' => 'Provision expense',
                    ]);

                    JournalEntryLine::create([
                        'journal_id' => $journal->id,
                        'coa_id' => $allowanceCoa->id,
                        'debit' => 0,
                        'credit' => $prov['provision_amount'],
                        'memo' => 'Provision allowance',
                    ]);

                    $provision->update(['journal_id' => $journal->id]);
                }

                $posted++;
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username,
                'action' => 'POST',
                'entity_type' => 'LoanProvision',
                'entity_id' => null,
                'entity_code' => 'PROVISION',
                'summary' => 'Posted provisions: ' . $posted . ' loans, TZS ' . number_format($result['total_provision']) . ' as of ' . $asOfDate,
                'institution_id' => $institution?->id,
            ]);

            session()->forget('provision_preview');
            session()->flash('posted', $posted);
        });

        return redirect()->route('accounting.provisions')
            ->with('success', 'Provisions posted: ' . $posted . ' loans, total TZS ' . number_format($result['total_provision']));
    }

    public function rules_save(Request $request)
    {
        $data = $request->validate([
            'id' => ['nullable', 'exists:provisioning_rules,id'],
            'name' => ['required', 'string', 'max:255'],
            'min_par_days' => ['required', 'integer', 'min:0'],
            'max_par_days' => ['nullable', 'integer', 'gte:min_par_days'],
            'provision_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $institution = \App\Support\Tenant::institution();
        $payload = [
            'name' => $data['name'],
            'min_par_days' => $data['min_par_days'],
            'max_par_days' => $data['max_par_days'] ?? null,
            'provision_percentage' => $data['provision_percentage'],
            'description' => $data['description'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ];

        if (!empty($data['id'])) {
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

    private function calculateProvisions(string $asOfDate)
    {
        $rules = ProvisioningRule::where('is_active', true)->orderBy('min_par_days')->get();
        if ($rules->isEmpty()) {
            return ['status' => false, 'error' => 'No provisioning rules defined.'];
        }

        $overdueLoans = \App\Support\Tenant::applyScope(
                DB::table('loans as la')
                    ->join('repayment_schedules as rs', function ($join) {
                        $join->on('rs.loan_id', '=', 'la.id')
                            ->on('rs.institution_id', '=', 'la.institution_id');
                    })
                    ->select(
                        'la.id as loan_id',
                        'la.branch_id',
                        DB::raw('COALESCE(SUM(rs.principal - rs.paid_principal), 0) as outstanding'),
                        DB::raw('MIN(rs.due_date) as earliest_due')
                    )
                    ->whereIn('la.status', ['Disbursed', 'Active'])
                    ->where('rs.status', 'Pending')
                    ->where('rs.due_date', '<', $asOfDate),
                'la.institution_id'
            )
            ->groupBy('la.id', 'la.branch_id')
            ->get();

        $provisions = [];
        $totalProvision = 0;

        foreach ($overdueLoans as $loan) {
            $dpd = $loan->earliest_due
                ? (int) Carbon::parse($loan->earliest_due)->diffInDays(Carbon::parse($asOfDate))
                : 0;

            $appliedRule = $rules->first(fn ($rule) =>
                $dpd >= (int) $rule->min_par_days
                && ($rule->max_par_days === null || $dpd <= (int) $rule->max_par_days)
            );

            if (!$appliedRule) {
                continue;
            }

            $provisionAmount = round($loan->outstanding * $appliedRule->provision_percentage / 100, 2);
            if ($provisionAmount <= 0) {
                continue;
            }

            $provisions[] = [
                'loan_id' => $loan->loan_id,
                'provisioning_rule_id' => $appliedRule->id,
                'outstanding_principal' => $loan->outstanding,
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