<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Charge;
use App\Models\ChargeApplication;
use App\Models\Coa;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Services\JournalPoster;
use App\Services\SavingsCharges;
use App\Services\SavingsFees;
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

        $savingsProducts = SavingsProduct::where('is_active', true)->where('type', 'savings')->orderBy('name')->get();

        return view('accounting.charges', compact('charges', 'coaAccounts', 'products', 'savingsProducts', 'stats'));
    }

    public function store(Request $request, SavingsFees $fees)
    {
        $data = $request->validate([
            'id' => ['nullable', Tenant::exists('charges')],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:255', Tenant::unique('charges')->ignore($request->input('id'))],
            'charge_type' => ['required', 'in:flat,percentage'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'percentage' => ['nullable', 'numeric', 'min:0'],
            'collection_type' => ['nullable', Rule::in(array_keys(Charge::WHEN))],
            'income_account_id' => ['nullable', Tenant::exists('coas')],
            'is_penalty' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'module' => ['nullable', 'in:loan,savings,both,client'],
            'product_id' => ['nullable', Tenant::exists('loan_products')],
            'savings_product_id' => ['nullable', Tenant::exists('savings_products')],
            'due_day' => ['nullable', 'integer', 'between:1,31'],
            'due_month' => ['nullable', 'integer', 'between:1,12'],
            'description' => ['nullable', 'string'],
        ]);

        if (($data['module'] ?? null) === 'client' && $data['charge_type'] === 'percentage') {
            throw ValidationException::withMessages(['charge_type' => 'A fee of a client is an amount: there is nothing to take a percentage of.']);
        }
        $institution = Tenant::institution();

        $payload = [
            'name' => $data['name'],
            'code' => strtoupper($data['code']),
            'charge_type' => $data['charge_type'],
            'amount' => $data['amount'] ?? 0,
            'percentage' => $data['percentage'] ?? 0,
            'collection_type' => $this->when($data['module'] ?? 'loan', $data['collection_type'] ?? Charge::AT_PAYOUT),
            'savings_product_id' => $data['savings_product_id'] ?? null,
            'due_day' => $data['due_day'] ?? null,
            'due_month' => $data['due_month'] ?? null,
            'income_account_id' => $data['income_account_id'] ?? null,
            'is_penalty' => $request->boolean('is_penalty'),
            'is_active' => $request->boolean('is_active'),
            'module' => $data['module'] ?? 'loan',
            'product_id' => $data['product_id'] ?? null,
            'description' => $data['description'] ?? null,
        ];

        if (! empty($data['id'])) {
            $charge = Charge::findOrFail($data['id']);
            $charge->update($fees->prepare($charge, $payload));
            $told = $fees->tell($charge);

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

            return redirect()->route('accounting.charges')->with('success', 'Charge updated.'.$this->notice($charge, $told));
        }

        $payload = array_merge($payload, [
            'institution_id' => $institution?->id,
            'branch_id' => Auth::user()->branch_id,
            'created_by' => Auth::id(),
        ]);

        $charge = Charge::create($fees->prepare(null, $payload));
        $told = $fees->tell($charge);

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

        return redirect()->route('accounting.charges')->with('success', 'Charge created.'.$this->notice($charge, $told));
    }

    private function notice(Charge $charge, int $told): string
    {
        $from = $charge->next_from ?? ($charge->starts_on?->isFuture() ? $charge->starts_on : null);

        return $from ? ' For savers it begins on '.$from->format('d M Y').', and '.$told.' of them will be told.' : '';
    }

    /** Savings accounts have no payout, and loans have no withdrawals: what does not fit is added by staff. */
    private function when(string $module, string $wanted): string
    {
        if ($module === 'client') {
            return Charge::ON_REQUEST;
        }
        $fits = $module === 'loan' ? in_array($wanted, [Charge::AT_PAYOUT, Charge::ON_REQUEST], true) : $module === 'both' || $wanted !== Charge::AT_PAYOUT;

        return $fits ? $wanted : Charge::ON_REQUEST;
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

        $charge = Charge::usableOn($loan ? 'loan' : 'savings', Charge::ON_REQUEST, $loan ? $loan->product_id : SavingsAccount::findOrFail($data['savings_account_id'])->product_id)->findOrFail($data['charge_id']);

        $amount = DB::transaction(function () use ($charge, $loan, $data, $journals): float {
            if (! $loan) {
                try {
                    return (float) app(SavingsCharges::class)->add(SavingsAccount::findOrFail($data['savings_account_id']), $charge, (int) Auth::id())->amount;
                } catch (\DomainException $e) {
                    throw ValidationException::withMessages(['charge_id' => $e->getMessage()]);
                }
            }
            $amount = $charge->amountOn((float) ($loan->disbursed_amount ?? $loan->applied_amount));

            if ($amount <= 0) {
                throw ValidationException::withMessages(['charge_id' => 'This charge comes to zero here.']);
            }

            $application = ChargeApplication::create([
                'charge_id' => $charge->id, 'reference_type' => 'loan', 'reference_id' => $loan->id, 'amount' => $amount,
                'payment_method' => $data['payment_method'], 'status' => 'Collected', 'collected_at' => now(),
                'institution_id' => $loan->institution_id, 'created_by' => Auth::id(),
            ]);

            $journals->post($journals->charge($application, $loan));
            AuditLog::record('CHARGE', $loan, $loan->loan_no, $charge->name.' TZS '.number_format($amount));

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
