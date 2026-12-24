<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Charge;
use App\Models\ChargeApplication;
use App\Models\Coa;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\SavingsAccount;
use App\Services\JournalPoster;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ChargeController extends Controller
{
    public function index()
    {
        $charges = Charge::orderBy('name')->get();
        $coaAccounts = Coa::where('is_active', true)->orderBy('code')->get();
        $products = LoanProduct::where('is_active', true)->orderBy('name')->get();

        $stats = [
            'total' => $charges->count(),
            'active' => $charges->where('is_active', true)->count(),
            'loan' => $charges->where('module', 'loan')->count(),
            'penalties' => $charges->where('is_penalty', true)->count(),
        ];

        return view('accounting.charges', compact('charges', 'coaAccounts', 'products', 'stats'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'id' => ['nullable', Tenant::exists('charges')],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:255', Rule::unique('charges')->ignore($request->input('id'))],
            'charge_type' => ['required', 'in:flat,percentage'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'percentage' => ['nullable', 'numeric', 'min:0'],
            'collection_type' => ['nullable', 'in:'.Charge::AT_PAYOUT.','.Charge::ON_REQUEST],
            'income_account_id' => ['nullable', Tenant::exists('coas')],
            'is_penalty' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'module' => ['nullable', 'in:loan,savings,both'],
            'product_id' => ['nullable', Tenant::exists('loan_products')],
            'description' => ['nullable', 'string'],
        ]);

        $institution = Tenant::institution();

        $payload = [
            'name' => $data['name'],
            'code' => strtoupper($data['code']),
            'charge_type' => $data['charge_type'],
            'amount' => $data['amount'] ?? 0,
            'percentage' => $data['percentage'] ?? 0,
            // Savings accounts have no payout, so their charges are always added by staff.
            'collection_type' => ($data['module'] ?? 'loan') === 'savings' ? Charge::ON_REQUEST : ($data['collection_type'] ?? Charge::AT_PAYOUT),
            'income_account_id' => $data['income_account_id'] ?? null,
            'is_penalty' => $request->boolean('is_penalty'),
            'is_active' => $request->boolean('is_active'),
            'module' => $data['module'] ?? 'loan',
            'product_id' => $data['product_id'] ?? null,
            'description' => $data['description'] ?? null,
        ];

        if (! empty($data['id'])) {
            $charge = Charge::findOrFail($data['id']);
            $charge->update($payload);

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username,
                'action' => 'UPDATE',
                'entity_type' => 'Charge',
                'entity_id' => $charge->id,
                'entity_code' => $charge->code,
                'summary' => 'Updated charge: '.$charge->name,
                'institution_id' => $institution?->id,
            ]);

            return redirect()->route('accounting.charges')->with('success', 'Charge updated.');
        }

        $payload = array_merge($payload, [
            'institution_id' => $institution?->id,
            'branch_id' => Auth::user()->branch_id,
            'created_by' => Auth::id(),
        ]);

        $charge = Charge::create($payload);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CREATE',
            'entity_type' => 'Charge',
            'entity_id' => $charge->id,
            'entity_code' => $charge->code,
            'summary' => 'Created charge: '.$charge->name,
            'institution_id' => $institution?->id,
        ]);

        return redirect()->route('accounting.charges')->with('success', 'Charge created.');
    }

    public function show(Charge $charge)
    {
        return response()->json($charge);
    }

    /** Add a charge to a loan, paid now in money, or to a savings account, taken from its balance. */
    public function apply(Request $request, JournalPoster $journals): RedirectResponse
    {
        $data = $request->validate([
            'charge_id' => ['required', Tenant::exists('charges')],
            'loan_id' => ['nullable', 'required_without:savings_account_id', Tenant::exists('loans')],
            'savings_account_id' => ['nullable', 'prohibits:loan_id', Tenant::exists('savings_accounts')],
            'payment_method' => ['nullable', 'required_with:loan_id', 'in:Cash,Bank,Mobile_Money'],
        ]);
        $loan = isset($data['loan_id']) ? Loan::findOrFail($data['loan_id']) : null;
        Gate::authorize($loan ? 'loans.repay' : 'savings.transact');

        $charge = Charge::usableOn($loan ? 'loan' : 'savings', Charge::ON_REQUEST, $loan?->product_id)->findOrFail($data['charge_id']);

        $amount = DB::transaction(function () use ($charge, $loan, $data, $journals): float {
            $on = $loan ?? SavingsAccount::whereKey($data['savings_account_id'])->lockForUpdate()->firstOrFail();
            $amount = $charge->amountOn((float) ($loan?->disbursed_amount ?? $loan?->applied_amount ?? $on->balance));

            if ($amount <= 0) {
                throw ValidationException::withMessages(['charge_id' => 'This charge comes to zero here.']);
            }

            $application = ChargeApplication::create([
                'charge_id' => $charge->id, 'reference_type' => $loan ? 'loan' : 'savings_account', 'reference_id' => $on->id, 'amount' => $amount,
                'payment_method' => $loan ? $data['payment_method'] : null, 'status' => 'Collected', 'collected_at' => now(),
                'institution_id' => $on->institution_id, 'created_by' => Auth::id(),
            ]);

            if (! $loan) {
                if ($on->status !== 'Active' || $on->balance < $amount) {
                    throw ValidationException::withMessages(['charge_id' => 'The account must be active and hold at least TZS '.number_format($amount).'.']);
                }
                $before = $on->balance;
                $on->decrement('balance', $amount);
                $on->transactions()->create([
                    'type' => 'Charge', 'amount' => $amount, 'balance_before' => $before, 'balance_after' => $on->balance,
                    'reference' => 'CHG-'.str_pad((string) $application->id, 6, '0', STR_PAD_LEFT), 'description' => $charge->name, 'created_by' => Auth::id(),
                ]);
            }

            $journals->post($journals->charge($application, $on));
            AuditLog::record('CHARGE', $on, $loan?->loan_no ?? $on->account_no, $charge->name.' TZS '.number_format($amount));

            return $amount;
        });

        return back()->with('success', $charge->name.' of TZS '.number_format($amount).' recorded.');
    }

    public function toggle(Charge $charge)
    {
        $charge->update(['is_active' => ! $charge->is_active]);

        return redirect()->route('accounting.charges')
            ->with('success', 'Charge "'.$charge->name.'" '.($charge->is_active ? 'activated' : 'deactivated').'.');
    }
}
