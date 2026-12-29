<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\FixedDeposit;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Services\InterestTaxes;
use App\Services\TermDeposits;
use App\Support\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FixedDepositController extends Controller
{
    public function __construct(private readonly TermDeposits $deposits, private readonly InterestTaxes $taxes) {}

    public function index(Request $request)
    {
        $query = FixedDeposit::with(['client']);

        if ($request->filled('search')) {
            $query->where(fn ($any) => $any->where('deposit_no', 'like', "%{$request->search}%")
                ->orWhereHas('client', fn ($q) => $q->where('first_name', 'like', "%{$request->search}%")
                    ->orWhere('last_name', 'like', "%{$request->search}%")));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $stats = [
            'total' => FixedDeposit::count(),
            'active' => FixedDeposit::whereIn('status', ['Active', 'Matured'])->count(),
            'principal' => FixedDeposit::whereIn('status', ['Active', 'Matured'])->sum('principal_amount'),
            'expected_interest' => FixedDeposit::whereIn('status', ['Active', 'Matured'])->sum('expected_interest'),
        ];

        $deposits = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('savings.fixed_deposits.index', compact('deposits', 'stats'));
    }

    public function create(): View
    {
        return view('savings.fixed_deposits.create', [
            'deposit' => new FixedDeposit, 'clients' => Client::where('is_active', true)->orderBy('first_name')->get(),
            'products' => SavingsProduct::with('rateSteps')->where('is_active', true)->where('type', 'fixed_deposit')->orderBy('name')->get(),
            'accounts' => SavingsAccount::where('status', 'Active')->orderBy('account_no')->get(['id', 'account_no', 'client_id', 'balance']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['required', Tenant::exists('clients')],
            'product_id' => ['nullable', Tenant::exists('savings_products')],
            'principal_amount' => ['required', 'numeric', 'min:5000'],
            'tenor_days' => ['required', 'integer', 'min:7', 'max:7300'],
            'interest_rate' => ['nullable', 'required_without:product_id', 'numeric', 'min:0', 'max:100'],
            'start_date' => ['nullable', 'date'],
            'auto_renewal' => ['nullable', 'boolean'],
            'payment_method' => ['nullable', 'in:Cash,Bank,Mobile_Money,Savings'],
            'savings_account_id' => ['nullable', Tenant::exists('savings_accounts')],
            'at_maturity' => ['nullable', Rule::in(array_keys(FixedDeposit::AT_MATURITY))],
            'interest_every' => ['nullable', Rule::in(array_keys(FixedDeposit::INTEREST_EVERY))],
        ]);

        try {
            $product = SavingsProduct::where('type', 'fixed_deposit')->find($data['product_id'] ?? null);
            // Only somebody who sets the rates may agree on one that the product does not give.
            $agreed = isset($data['interest_rate']) && (! $product || $request->user()->can('savings.products')) ? (float) $data['interest_rate'] : null;
            $deposit = $this->deposits->openFixed([
                ...$this->deposits->terms($product, (float) $data['principal_amount'], (int) $data['tenor_days'], $agreed),
                'client_id' => (int) $data['client_id'], 'principal_amount' => $data['principal_amount'], 'tenor_days' => (int) $data['tenor_days'], 'start_date' => $data['start_date'] ?? null,
                'payment_method' => $data['payment_method'] ?? 'Cash', 'savings_account_id' => $data['savings_account_id'] ?? null,
                'at_maturity' => $data['at_maturity'] ?? ($request->boolean('auto_renewal') ? 'renew' : 'wait'), 'interest_every' => $data['interest_every'] ?? 'end',
                'institution_id' => Tenant::institution()?->id, 'branch_id' => $request->user()->branch_id,
            ], $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }

        return redirect()->route('savings.fixed_deposits.show', $deposit)->with('success', 'Fixed deposit opened: '.$deposit->deposit_no);
    }

    public function show(FixedDeposit $deposit): View
    {
        return view('savings.fixed_deposits.show', [
            'deposit' => $deposit->load(['client', 'product.rateSteps', 'savingsAccount']), 'tax' => $this->taxes->on($deposit->client, $deposit->interestIfClosedOn(today()) - (float) $deposit->interest_paid_out),
        ]);
    }

    public function close(Request $request, FixedDeposit $deposit): RedirectResponse
    {
        abort_unless(in_array($deposit->status, ['Active', 'Matured'], true), 403, 'This deposit is already closed.');
        $data = $request->validate([
            'early_close_penalty' => ['nullable', 'numeric', 'min:0', 'max:'.(today()->lt($deposit->maturity_date) ? $deposit->interestEarnedBy(today()) : 0)],
            'payment_method' => ['nullable', 'in:Cash,Bank,Mobile_Money,Savings'],
        ]);

        try {
            $pays = $this->deposits->closeFixed($deposit, $data['payment_method'] ?? 'Cash', (float) ($data['early_close_penalty'] ?? 0), $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', ($data['payment_method'] ?? 'Cash') === 'Savings' ? 'Deposit closed. TZS '.number_format($pays).' is in the savings.' : 'Deposit closed. Pay the client TZS '.number_format($pays).'.');
    }
}
