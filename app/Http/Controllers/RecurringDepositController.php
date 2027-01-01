<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\RecurringDeposit;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Services\ComingUp;
use App\Services\InterestTaxes;
use App\Services\PdfPaper;
use App\Services\TermDeposits;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RecurringDepositController extends Controller
{
    public function __construct(private readonly TermDeposits $deposits, private readonly InterestTaxes $taxes) {}

    public function index(Request $request)
    {
        $query = RecurringDeposit::with(['client']);

        $query->searched($request->query('search'));
        $query->when($request->boolean('ending'), fn ($ending) => $ending->ending(ComingUp::SOON));

        $stats = [
            'total' => RecurringDeposit::count(),
            'active' => RecurringDeposit::where('status', 'Active')->count(),
            'balance' => RecurringDeposit::sum('balance'),
            'each' => RecurringDeposit::where('status', 'Active')->sum('installment_amount'),
        ];

        $deposits = $query->orderByDesc('id')->listing(search: false);

        return view('savings.recurring_deposits.index', compact('deposits', 'stats'));
    }

    public function create(): View
    {
        return view('savings.recurring_deposits.create', [
            'deposit' => new RecurringDeposit, 'clients' => Client::where('is_active', true)->orderBy('first_name')->get(),
            'products' => SavingsProduct::with('rateSteps')->where('is_active', true)->where('type', 'recurring_deposit')->orderBy('name')->get(),
            'accounts' => SavingsAccount::where('status', 'Active')->orderBy('account_no')->get(['id', 'account_no', 'client_id', 'balance']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['required', Tenant::exists('clients')],
            'product_id' => ['nullable', Tenant::exists('savings_products')],
            'installment_amount' => ['required', 'numeric', 'min:1000'],
            'total_installments' => ['required', 'integer', 'min:3', 'max:520'],
            'installment_frequency' => ['nullable', Rule::in(array_keys(RecurringDeposit::EVERY))],
            'interest_rate' => ['nullable', 'required_without:product_id', 'numeric', 'min:0', 'max:100'],
            'start_date' => ['nullable', 'date'],
            'savings_account_id' => ['nullable', Tenant::exists('savings_accounts')],
            'auto_pay' => ['nullable', 'boolean'],
            'at_maturity' => ['nullable', 'in:wait,savings'],
        ]);

        try {
            $product = SavingsProduct::where('type', 'recurring_deposit')->find($data['product_id'] ?? null);
            $every = $data['installment_frequency'] ?? 'monthly';
            $start = Carbon::parse($data['start_date'] ?? today());
            $days = (int) $start->diffInDays(RecurringDeposit::dueOn($start, (int) $data['total_installments'], $every));
            $agreed = isset($data['interest_rate']) && (! $product || $request->user()->can('savings.products')) ? (float) $data['interest_rate'] : null;
            // The rate goes by what the client will have put in at the end.
            $deposit = $this->deposits->openRecurring([
                ...$this->deposits->terms($product, (float) $data['installment_amount'] * $data['total_installments'], $days, $agreed),
                'client_id' => (int) $data['client_id'], 'installment_amount' => $data['installment_amount'], 'total_installments' => (int) $data['total_installments'], 'installment_frequency' => $every,
                'start_date' => $start->toDateString(), 'savings_account_id' => $data['savings_account_id'] ?? null, 'auto_pay' => $request->boolean('auto_pay'), 'at_maturity' => $data['at_maturity'] ?? 'wait',
                'institution_id' => Tenant::institution()?->id, 'branch_id' => $request->user()->branch_id,
            ], $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }

        return redirect()->route('savings.recurring_deposits.show', $deposit)->with('success', 'Recurring deposit opened: '.$deposit->deposit_no);
    }

    public function show(RecurringDeposit $deposit): View
    {
        $deposit->load(['client', 'product.rateSteps', 'savingsAccount', 'installments' => fn ($q) => $q->orderBy('installment_no')]);
        $interest = $deposit->interestIfClosedOn(today());

        return view('savings.recurring_deposits.show', ['deposit' => $deposit, 'interest' => $interest, 'lateFee' => $deposit->installments->where('status', '!=', 'Paid')->sum(fn ($one) => $deposit->feeFor($one, today())), 'tax' => $this->taxes->on($deposit->client, $interest)]);
    }

    /** Receive the next unpaid contributions. */
    public function pay(Request $request, RecurringDeposit $deposit): RedirectResponse
    {
        abort_unless($deposit->status === 'Active', 403, 'This deposit is not active.');
        $data = $request->validate(['installments' => ['nullable', 'integer', 'min:1'], 'payment_method' => ['nullable', 'in:Cash,Bank,Mobile_Money,Savings'], 'reference' => ['nullable', 'required_if:payment_method,Bank,Mobile_Money', 'string', 'max:100']]);

        try {
            $received = $this->deposits->contribute($deposit, (int) ($data['installments'] ?? 1), $data['payment_method'] ?? 'Cash', $request->user()->id, $data['reference'] ?? null);
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['installments' => $e->getMessage()]);
        }

        return back()->with('success', 'Received TZS '.number_format($received).'.');
    }

    /** Take back the last contribution, typed by mistake. */
    public function undo(Request $request, RecurringDeposit $deposit): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);

        try {
            $amount = $this->deposits->undoContribution($deposit, $data['reason'], $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'A contribution of TZS '.number_format($amount).' was taken back.');
    }

    /** What the client has paid in so far, to take home. */
    public function certificate(RecurringDeposit $deposit): Response
    {
        return PdfPaper::show('savings.papers.contributions', ['deposit' => $deposit->load(['client', 'product', 'institution', 'installments' => fn ($query) => $query->orderBy('installment_no')])], 'deposit-'.$deposit->deposit_no.'.pdf');
    }

    /** Return the contributions with the interest earned so far. */
    public function close(Request $request, RecurringDeposit $deposit): RedirectResponse
    {
        abort_unless(in_array($deposit->status, ['Active', 'Matured'], true), 403, 'This deposit is already closed.');
        $data = $request->validate(['payment_method' => ['nullable', 'in:Cash,Bank,Mobile_Money,Savings'], 'reference' => ['nullable', 'required_if:payment_method,Bank,Mobile_Money', 'string', 'max:100']]);

        try {
            $pays = $this->deposits->closeRecurring($deposit, $data['payment_method'] ?? 'Cash', $request->user()->id, $data['reference'] ?? null);
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', ($data['payment_method'] ?? 'Cash') === 'Savings' ? 'Deposit closed. TZS '.number_format($pays).' is in the savings.' : 'Deposit closed. Pay the client TZS '.number_format($pays).'.');
    }
}
