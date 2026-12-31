<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Charge;
use App\Models\ChargeApplication;
use App\Models\Client;
use App\Models\FixedDeposit;
use App\Models\Group;
use App\Models\InstitutionSetting;
use App\Models\InterestPosting;
use App\Models\Loan;
use App\Models\RecurringDeposit;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Services\DepositLaw;
use App\Services\InterestOwed;
use App\Services\PdfPaper;
use App\Services\SavingsAccounts;
use App\Services\SavingsCharges;
use App\Services\SavingsNotices;
use App\Services\SavingsService;
use App\Services\SavingsStatements;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SavingsAccountController extends Controller
{
    public function __construct(private SavingsService $savings) {}

    public function index(Request $request)
    {
        $query = SavingsAccount::with(['client', 'product', 'people']);

        $query->searched($request->query('search'));
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        match ($request->query('sleep')) {
            'dormant' => $query->where('status', 'Active')->where('is_dormant', true), 'inactive' => $query->where('status', 'Active')->where('is_dormant', false)->whereNotNull('inactive_since'), default => null,
        };

        $stats = [
            'total' => SavingsAccount::count(),
            'active' => SavingsAccount::where('status', 'Active')->count(),
            'balance' => SavingsAccount::sum('balance'),
            'interest_accrued' => SavingsAccount::sum('interest_accrued'),
            'asleep' => SavingsAccount::where('status', 'Active')->where(fn ($query) => $query->where('is_dormant', true)->orWhereNotNull('inactive_since'))->count(),
        ];

        $accounts = $query->orderByDesc('id')->listing(search: false);

        return view('savings.index', compact('accounts', 'stats'));
    }

    public function create()
    {
        $onlyCompulsory = app(DepositLaw::class)->onlyCompulsory((int) Tenant::institution()?->id);

        return view('savings.create', [
            'account' => new SavingsAccount, 'onlyCompulsory' => $onlyCompulsory, 'groups' => Group::orderBy('name')->get(['id', 'name']),
            'clients' => Client::where('is_active', true)->orderBy('first_name')->get(),
            'products' => SavingsProduct::where('is_active', true)->where('type', 'savings')->when($onlyCompulsory, fn ($query) => $query->where('is_compulsory', true))->get(),
        ]);
    }

    public function store(Request $request, SavingsAccounts $accounts): RedirectResponse
    {
        $data = $request->validate(['client_id' => ['required', Tenant::exists('clients')], 'product_id' => ['required', Tenant::exists('savings_products')]] + $this->ownerRules());

        try {
            $account = $accounts->open([...Arr::except($data, 'people'), 'institution_id' => (int) Tenant::institution()?->id, 'branch_id' => Auth::user()->branch_id], $data['people'] ?? [], (int) Auth::id());
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }

        return redirect()->route('savings.show', $account)->with('success', 'Savings account opened successfully: '.$account->account_no);
    }

    /** Who owns the account and who signs for it. */
    public function owners(Request $request, SavingsAccount $account, SavingsAccounts $accounts): RedirectResponse
    {
        abort_unless($account->status === 'Active', 409, 'Account is not active.');
        $data = $request->validate($this->ownerRules());

        try {
            $accounts->change($account, Arr::except($data, 'people'), $data['people'] ?? []);
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }

        return back()->with('success', 'Saved.');
    }

    /** @return array<string, array<int, mixed>> */
    private function ownerRules(): array
    {
        return [
            'kind' => ['nullable', Rule::in(array_keys(SavingsAccount::KINDS))], 'title' => ['nullable', 'string', 'max:255'], 'group_id' => ['nullable', Tenant::exists('groups')],
            'signs_needed' => ['nullable', 'integer', 'between:1,10'], 'people' => ['nullable', 'array', 'max:10'],
            'people.*.client_no' => ['nullable', 'string', 'max:50'], 'people.*.full_name' => ['nullable', 'string', 'max:255'], 'people.*.relationship' => ['nullable', 'string', 'max:255'],
            'people.*.phone' => ['nullable', 'string', 'max:20'], 'people.*.id_number' => ['nullable', 'string', 'max:60'], 'people.*.may_sign' => ['nullable', 'boolean'],
        ];
    }

    public function show(SavingsAccount $account)
    {
        $account->load(['client', 'product.rates', 'interestTo', 'people.client', 'group', 'transactions' => fn ($q) => $q->orderByDesc('id')]);

        $charges = Charge::usableOn('savings', Charge::ON_REQUEST, $account->product_id)->orderBy('name')->get();

        $loans = Loan::where('client_id', $account->client_id)->whereIn('status', ['Disbursed', 'Active'])->get();

        return view('savings.show', [
            'account' => $account, 'charges' => $charges, 'loans' => $loans, 'due' => $account->chargesDue()->with('charge')->get(),
            'owed' => $account->status === 'Active' ? $this->savings->owedToday($account) : null, 'groups' => Group::orderBy('name')->get(['id', 'name']),
            'others' => SavingsAccount::where('client_id', $account->client_id)->whereKeyNot($account->id)->where('status', 'Active')->get(['id', 'account_no']),
        ]);
    }

    /** How far below zero the account may go. */
    public function overdraft(Request $request, SavingsAccount $account): RedirectResponse
    {
        $data = $request->validate(['overdraft_limit' => ['required', 'numeric', 'min:'.max(0, -(float) $account->balance), 'max:'.(float) $account->product?->overdraft_max]], [
            'overdraft_limit.max' => 'The product allows at most TZS :max.', 'overdraft_limit.min' => 'The account is already TZS :min below zero.',
        ]);
        abort_unless($account->status === 'Active', 409, 'Account is not active.');
        $account->update($data);
        AuditLog::record('OVERDRAFT', $account, $account->account_no, 'Overdraft limit set to TZS '.number_format((float) $data['overdraft_limit']));

        return back()->with('success', $data['overdraft_limit'] > 0 ? 'The account may now go TZS '.number_format((float) $data['overdraft_limit']).' below zero.' : 'The account has no overdraft any more.');
    }

    /** Which account of the client gets the interest of this one. */
    public function interestTo(Request $request, SavingsAccount $account): RedirectResponse
    {
        $data = $request->validate(['interest_to_id' => ['nullable', Rule::exists('savings_accounts', 'id')->where('client_id', $account->client_id)->where('status', 'Active')->whereNot('id', $account->id)]]);
        $account->update(['interest_to_id' => $data['interest_to_id'] ?? null]);
        AuditLog::record('UPDATE', $account, $account->account_no, 'Interest goes to '.($account->refresh()->interestTo?->account_no ?? 'the account itself'));

        return back()->with('success', 'Saved.');
    }

    public function waiveCharge(Request $request, ChargeApplication $application, SavingsCharges $charges): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        abort_unless($application->reference_type === 'savings_account', 404);

        try {
            $charges->waive($application, $data['reason'], (int) Auth::id());
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'The charge was waived.');
    }

    /** The owner of unclaimed savings came back. */
    public function giveBack(SavingsAccount $account): RedirectResponse
    {
        try {
            $this->savings->giveBack($account, (int) Auth::id());
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'The account is open again with its money.');
    }

    public function deposit(Request $request, SavingsAccount $account): RedirectResponse
    {
        abort_unless($account->status === 'Active', 403, 'Account is not active.');

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:'.max(500, (float) $account->product?->min_deposit)],
            'description' => ['nullable', 'string'],
            'payment_method' => ['nullable', 'in:Cash,Bank,Mobile_Money'],
        ] + $this->paidRules());

        $transaction = $this->orFail(fn () => $this->savings->deposit($account, round((float) $data['amount']), $data['payment_method'] ?? 'Cash', $data['description'] ?? null, Auth::id(), ['payer_reference' => $data['reference'] ?? null]));

        return back()->with('receipt', route('savings.receipt', $transaction))->with('success', 'Deposit of TZS '.number_format($transaction->amount).' recorded successfully. Balance: TZS '.number_format($transaction->balance_after));
    }

    public function withdraw(Request $request, SavingsAccount $account): RedirectResponse
    {
        abort_unless($account->status === 'Active', 403, 'Account is not active.');

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:'.max(500, (float) $account->product?->min_withdrawal)],
            'description' => ['nullable', 'string'],
            'payment_method' => ['nullable', 'in:Cash,Bank,Mobile_Money'],
        ] + $this->paidRules());

        $transaction = $this->orFail(fn () => $this->savings->withdraw($account, round((float) $data['amount']), $data['payment_method'] ?? 'Cash', $data['description'] ?? null, Auth::id(), $this->paid($data)));

        return back()->with('receipt', route('savings.receipt', $transaction))->with('success', 'Withdrawal of TZS '.number_format($transaction->amount).' recorded successfully. Balance: TZS '.number_format($transaction->balance_after));
    }

    /** Pay a running loan of the same client out of the savings. */
    public function payLoan(Request $request, SavingsAccount $account): RedirectResponse
    {
        Gate::authorize('loans.repay');

        $data = $request->validate([
            'loan_id' => ['required', Tenant::exists('loans')],
            'amount' => ['required', 'numeric', 'min:1'],
            'signed_by' => ['nullable', 'array'], 'signed_by.*' => ['integer'],
        ]);
        $loan = Loan::findOrFail($data['loan_id']);
        $repayment = $this->orFail(fn () => $this->savings->payLoan($account, $loan, round((float) $data['amount']), Auth::id(), array_map('intval', $data['signed_by'] ?? [])));

        return back()->with('success', 'TZS '.number_format($repayment->amount).' from savings paid loan '.$loan->loan_no.' (receipt '.$repayment->payment_no.').');
    }

    public function reverse(Request $request, SavingsTransaction $transaction): RedirectResponse
    {
        $data = $request->validate(['reversal_reason' => ['required', 'string', 'min:5', 'max:255']]);
        $this->orFail(fn () => $this->savings->reverse($transaction, $data['reversal_reason'], Auth::id()));

        return back()->with('success', $transaction->reference.' was reversed.');
    }

    /** Keep part of the savings from being taken out, for example as security for a loan. Zero frees it. */
    public function hold(Request $request, SavingsAccount $account): RedirectResponse
    {
        $data = $request->validate([
            'held_amount' => ['required', 'numeric', 'min:0', 'max:'.max(0, (float) $account->balance - $account->guaranteed())],
            'held_reason' => ['nullable', 'required_unless:held_amount,0', 'string', 'max:255'],
        ]);
        $held = round((float) $data['held_amount'], 2);
        $account->update(['held_amount' => $held, 'held_reason' => $held > 0 ? $data['held_reason'] : null]);
        AuditLog::record('HOLD', $account, $account->account_no, $held > 0 ? 'Held TZS '.number_format($held).': '.$data['held_reason'] : 'Freed the held savings');

        return back()->with('success', $held > 0 ? 'TZS '.number_format($held).' is now held.' : 'Nothing is held on this account any more.');
    }

    /**
     * Show a broken savings rule next to the amount.
     *
     * @template T
     *
     * @param  callable(): T  $movement
     * @return T
     */
    private function orFail(callable $movement): mixed
    {
        try {
            return $movement();
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }
    }

    /** Pay out what is left, with the interest up to yesterday, and close the account. */
    public function close(Request $request, SavingsAccount $account): RedirectResponse
    {
        $data = $request->validate(['payment_method' => ['required', 'in:Cash,Bank,Mobile_Money']] + $this->paidRules());
        abort_unless($account->status === 'Active', 409, 'Only an active account can be closed.');
        $paid = $this->orFail(fn () => $this->savings->close($account, $data['payment_method'], (int) Auth::id(), $this->paid($data)));

        return back()->with('receipt', route('savings.transactions', [$account, 'pdf' => 1, 'from' => ($account->opened_at ?? $account->created_at)->toDateString()]))->with('receipt_name', 'Closing statement')->with('success', 'Account closed. TZS '.number_format($paid).' was paid out.');
    }

    /** What the owner saves for. A lock the owner asked for is taken off only by those who may free held savings. */
    public function goal(Request $request, SavingsAccount $account): RedirectResponse
    {
        abort_unless($account->status === 'Active', 409, 'Account is not active.');
        $data = $request->validate([
            'goal_name' => ['nullable', 'required_with:goal_amount', 'string', 'max:120'], 'goal_amount' => ['nullable', 'required_with:goal_name', 'numeric', 'min:1'],
            'goal_date' => ['nullable', 'date', 'after:today'], 'goal_locked' => ['nullable', 'boolean'],
        ]);
        $isLocked = $request->boolean('goal_locked') && filled($data['goal_amount'] ?? null);
        $isLooser = $account->isKeptForGoal() && (! $isLocked || (float) $data['goal_amount'] < $account->goal_amount || ($data['goal_date'] ?? null) !== $account->goal_date?->toDateString());
        if ($isLooser && $request->user()->cannot('savings.hold')) {
            return back()->withErrors(['general' => 'The owner locked this goal. Somebody who may free held savings has to change it.']);
        }
        $amount = filled($data['goal_amount'] ?? null) ? round((float) $data['goal_amount'], 2) : null;
        $account->update([
            'goal_name' => $data['goal_name'] ?? null, 'goal_amount' => $amount, 'goal_date' => $amount ? $data['goal_date'] ?? null : null, 'goal_locked' => $isLocked,
            'goal_reached_on' => $amount && $account->balance >= $amount ? ($account->goal_reached_on ?? today())->toDateString() : null,
        ]);
        AuditLog::record('UPDATE', $account, $account->account_no, $amount ? 'Saves TZS '.number_format($amount).' for '.$data['goal_name'].($isLocked ? ', locked' : '') : 'The goal was taken off');

        return back()->with('success', $amount ? 'The goal is saved.' : 'The goal was taken off.');
    }

    /** Stop money from leaving, coming in or both, for example by order of a court. */
    public function block(Request $request, SavingsAccount $account): RedirectResponse
    {
        $data = $request->validate(['blocked' => ['required', Rule::in(array_keys(SavingsAccount::BLOCKS))], 'block_reason' => ['required', 'string', 'min:5', 'max:255']]);
        $this->orFail(fn () => $this->savings->block($account, $data['blocked'], $data['block_reason']));

        return back()->with('success', 'The account is blocked.');
    }

    public function unblock(Request $request, SavingsAccount $account): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $this->orFail(fn () => $this->savings->unblock($account, $data['reason']));

        return back()->with('success', 'The account may be used again.');
    }

    /** The owner of an account that slept was seen, and uses it again. */
    public function wake(SavingsAccount $account): RedirectResponse
    {
        $this->orFail(fn () => $this->savings->wake($account));

        return back()->with('success', 'The account is in use again.');
    }

    /** @return array<string, array<int, mixed>> Money through a bank or a phone always has a number. */
    private function paidRules(): array
    {
        return ['reference' => ['nullable', 'required_if:payment_method,Bank,Mobile_Money', 'string', 'max:100'], 'signed_by' => ['nullable', 'array'], 'signed_by.*' => ['integer']];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{payer_reference: ?string, signed_by: list<int>}
     */
    private function paid(array $data): array
    {
        return ['payer_reference' => $data['reference'] ?? null, 'signed_by' => array_map('intval', $data['signed_by'] ?? [])];
    }

    /** The account's statement for a period, ready to print. */
    public function transactions(Request $request, SavingsAccount $account): View|Response
    {
        $data = app(SavingsStatements::class)->data($account, ReportPeriod::fromRequest($request, 'year'));
        if ($request->boolean('pdf')) {
            return PdfPaper::show('savings.papers.statement', $data, 'statement-'.$account->account_no.'.pdf');
        }

        return view('savings.transactions', $data);
    }

    // ==================== SAVINGS DASHBOARD ====================

    public function dashboard()
    {
        $stats = [
            'total_accounts' => SavingsAccount::where('status', 'Active')->count(),
            'total_balance' => (float) SavingsAccount::where('status', 'Active')->sum('balance'),
            'avg_balance' => (float) SavingsAccount::where('status', 'Active')->avg('balance') ?: 0,
            'total_deposits' => (float) SavingsTransaction::where('type', 'Deposit')->whereNull('reversed_at')->sum('amount'),
            'total_withdrawals' => (float) SavingsTransaction::where('type', 'Withdrawal')->whereNull('reversed_at')->sum('amount'),
            'interest_posted' => (float) SavingsTransaction::where('type', 'Interest')->whereNull('reversed_at')->sum('amount'),
        ];

        $recent = SavingsTransaction::with(['account.client', 'account.product'])
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        $monthExpr = DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', created_at)" : "DATE_FORMAT(created_at, '%Y-%m')";
        $rawTrends = SavingsTransaction::select(
            DB::raw("{$monthExpr} as month"),
            DB::raw("COALESCE(SUM(CASE WHEN type = 'Deposit' AND reversed_at IS NULL THEN amount ELSE 0 END), 0) as deposits"),
            DB::raw("COALESCE(SUM(CASE WHEN type = 'Withdrawal' AND reversed_at IS NULL THEN amount ELSE 0 END), 0) as withdrawals")
        )
            ->where('created_at', '>=', now()->subMonths(5)->startOfMonth())
            ->groupBy('month')
            ->orderBy('month')
            ->get();

        $trends = collect();
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->startOfMonth()->subMonths($i);
            $key = $month->format('Y-m');
            $row = $rawTrends->firstWhere('month', $key);
            $trends->push((object) [
                'month' => $month->format('M'),
                'deposits' => (float) ($row->deposits ?? 0),
                'withdrawals' => (float) ($row->withdrawals ?? 0),
            ]);
        }

        $byProduct = SavingsAccount::where('status', 'Active')->with('product')
            ->selectRaw('product_id, COUNT(*) as accounts')->groupBy('product_id')->orderByDesc('accounts')->get();
        $termDeposits = (float) FixedDeposit::whereIn('status', ['Active', 'Matured'])->sum('principal_amount')
            + (float) RecurringDeposit::sum('balance');
        $held = $stats['total_balance'] + $termDeposits;
        $lockedRatio = $held > 0 ? round($termDeposits / $held * 100, 1) : null;

        $law = app(DepositLaw::class);
        $institution = Tenant::institution();

        return view('savings.dashboard', compact('stats', 'recent', 'trends', 'byProduct', 'termDeposits', 'lockedRatio') + [
            'notices' => $institution ? InstitutionSetting::getValue($institution->id, SavingsNotices::SETTING) ?? 'on' : 'on', 'alerts' => $institution ? InstitutionSetting::getValue($institution->id, SavingsNotices::ALERTS) ?? 'off' : 'off',
            'statements' => $institution ? InstitutionSetting::getValue($institution->id, SavingsStatements::SETTING) ?? 'off' : 'off',
            'liquidity' => $institution ? $law->liquidity($institution) : null, 'compulsory' => $institution ? $law->compulsory($institution->id) : collect(), 'toGiveBack' => $institution ? $law->toGiveBack($institution->id) : collect(),
            'onlyCompulsory' => $institution && $law->onlyCompulsory($institution->id), 'isTierTwo' => $institution?->mfi_tier === 'Tier 2', 'licence' => $institution ? InstitutionSetting::getValue($institution->id, DepositLaw::LICENCE) : null,
            'asleep' => SavingsAccount::where('status', 'Active')->where('is_dormant', true)->count(), 'inactive' => SavingsAccount::where('status', 'Active')->where('is_dormant', false)->whereNotNull('inactive_since')->count(),
            'endingSoon' => FixedDeposit::where('status', 'Active')->whereDate('maturity_date', '<=', today()->addDays(30))->count(), 'lateContributions' => RecurringDeposit::where('status', 'Active')->whereHas('installments', fn ($query) => $query->where('status', 'Late'))->count(),
        ]);
    }

    // ==================== INTEREST POSTING ====================

    public function postInterestForm()
    {
        return view('savings.post_interest', ['products' => $this->productsWithInterest()] + $this->owedByNow());
    }

    public function postInterest(Request $request): View
    {
        $data = $request->validate([
            'product_id' => ['nullable', Tenant::exists('savings_products')],
            'as_of_date' => ['required', 'date', 'before:today'],
            'first_day' => ['nullable', 'date', 'before_or_equal:as_of_date'],
        ]);
        $until = CarbonImmutable::parse($data['as_of_date']);
        $firstDay = isset($data['first_day']) ? CarbonImmutable::parse($data['first_day']) : null;

        $results = SavingsProduct::when($data['product_id'] ?? null, fn ($query, $id) => $query->whereKey($id), fn ($query) => $query->where('is_active', true)->where('type', 'savings'))
            ->orderBy('name')->get()
            ->map(fn (SavingsProduct $product) => $this->savings->postInterest($product, $until, $firstDay, Auth::id()))->all();

        return view('savings.post_interest', [
            'products' => $this->productsWithInterest(),
            'results' => $results,
            'selectedProduct' => $request->product_id,
            'asOfDate' => $data['as_of_date'],
        ] + $this->owedByNow());
    }

    /** @return Collection<int, SavingsProduct> */
    private function productsWithInterest(): Collection
    {
        return SavingsProduct::where('is_active', true)->where('type', 'savings')->orderBy('name')->get();
    }

    /** @return array{owed: array<string, float>, isCounted: bool} What savers earned up to yesterday and were not given yet. */
    private function owedByNow(): array
    {
        $institution = Tenant::institution();
        $rows = $institution ? app(InterestOwed::class)->rows($institution->id, CarbonImmutable::yesterday()) : collect();

        return ['owed' => collect(['savings', 'fixed', 'recurring'])->mapWithKeys(fn (string $kind) => [$kind => (float) $rows->where('kind', $kind)->sum('amount')])->all(), 'isCounted' => $institution && InterestOwed::isOn($institution->id)];
    }

    /** Takes the last interest of a product back from everybody who got it. */
    public function undoInterest(Request $request, InterestPosting $posting): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        SavingsProduct::findOrFail($posting->product_id);

        try {
            $count = $this->savings->undoPosting($posting, $data['reason'], (int) Auth::id());
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'The interest was taken back from '.$count.' account(s). It can be posted again.');
    }

    /** Whether interest is a cost when it is earned or when it is given. */
    public function interestCost(Request $request, InterestOwed $owed): RedirectResponse
    {
        $way = $request->validate(['way' => ['required', 'in:earned,paid']])['way'];
        $institution = Tenant::institution();
        abort_unless($institution !== null, 409);

        $change = DB::transaction(function () use ($institution, $way, $owed): float {
            InstitutionSetting::setValue($institution->id, InterestOwed::SETTING, $way);
            AuditLog::record('UPDATE', $institution, null, 'Interest of savers is counted as a cost when it is '.$way);

            return $owed->post($institution->id, CarbonImmutable::yesterday(), (int) Auth::id());
        });

        return back()->with('success', 'Saved.'.($change != 0 ? ' The cost of interest changed by TZS '.number_format($change).'.' : ''));
    }

    /** What savers are told by itself. */
    public function messages(Request $request): RedirectResponse
    {
        $data = $request->validate(['savings_notices' => ['required', 'in:on,off'], 'savings_alerts' => ['required', 'in:off,out,all'], SavingsStatements::SETTING => ['sometimes', 'in:on,off']]);
        $institution = Tenant::institution();
        abort_unless($institution !== null, 409);
        foreach ($data as $key => $value) {
            InstitutionSetting::setValue($institution->id, $key, $value);
        }
        AuditLog::record('UPDATE', $institution, null, "Messages to savers: notices {$data['savings_notices']}, movements {$data['savings_alerts']}, monthly statements ".($data[SavingsStatements::SETTING] ?? 'as before'));

        return back()->with('success', 'Saved.');
    }

    /** The number of the letter that lets a lender take deposits. */
    public function licence(Request $request): RedirectResponse
    {
        $number = trim((string) ($request->validate(['deposit_licence' => ['nullable', 'string', 'max:100']])['deposit_licence'] ?? ''));
        $institution = Tenant::institution();
        abort_unless($institution !== null, 409);
        InstitutionSetting::setValue($institution->id, DepositLaw::LICENCE, $number);
        AuditLog::record('UPDATE', $institution, null, $number === '' ? 'Permission to take deposits removed' : 'Permission of the Bank of Tanzania to take deposits: '.$number);

        return back()->with('success', 'Saved.');
    }

    public function interestHistory(Request $request)
    {
        $postings = InterestPosting::with(['product', 'undoneBy'])
            ->orderByDesc('id')
            ->listing();

        // Only the newest posting of a product can be undone.
        $newest = InterestPosting::where('status', 'Posted')->selectRaw('MAX(id) as id')->groupBy('product_id')->pluck('id');

        return view('savings.interest_history', compact('postings', 'newest'));
    }

    // ==================== TRANSFER BETWEEN ACCOUNTS ====================

    public function transferForm(SavingsAccount $account)
    {
        abort_unless($account->status === 'Active', 403, 'Account is not active.');

        $account->load(['client', 'product']);

        $accounts = SavingsAccount::where('status', 'Active')
            ->where('id', '!=', $account->id)
            ->with('client')
            ->orderBy('account_no')
            ->get();

        return view('savings.transfer', compact('account', 'accounts'));
    }

    public function transfer(Request $request, SavingsAccount $account)
    {
        abort_unless($account->status === 'Active', 403, 'Source account is not active.');

        $data = $request->validate([
            'to_account_id' => ['required', Tenant::exists('savings_accounts')],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reference' => ['nullable', 'string', 'max:255'], 'signed_by' => ['nullable', 'array'], 'signed_by.*' => ['integer'],
        ]);

        if ((int) $data['to_account_id'] === $account->id) {
            return back()->withErrors(['to_account_id' => 'Cannot transfer to the same account.']);
        }

        $toAccount = SavingsAccount::findOrFail($data['to_account_id']);
        if ($toAccount->status !== 'Active') {
            return back()->withErrors(['to_account_id' => 'Destination account is not active.']);
        }

        $amount = round((float) $data['amount'], 2);
        if ($amount <= 0) {
            return back()->withErrors(['amount' => 'Amount must be greater than zero.']);
        }
        $this->orFail(fn () => $this->savings->transfer($account, $toAccount, $amount, $data['reference'] ?? null, Auth::id(), array_map('intval', $data['signed_by'] ?? [])));

        return redirect()->route('savings.show', $account)
            ->with('success', 'Transfer of TZS '.number_format($amount).' to '.$toAccount->account_no.' completed successfully.');
    }
}
