<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BankStatementLine;
use App\Models\Branch;
use App\Models\InstitutionSetting;
use App\Models\MoneyMove;
use App\Models\User;
use App\Services\Currencies;
use App\Services\MoneyAccounts;
use App\Services\MoneyTrail;
use App\Services\RateSource;
use App\Support\MoneyPlaces;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The accounts that hold money, what moved through them, and what became of it. */
class MoneyController extends Controller
{
    public function __construct(private readonly MoneyAccounts $accounts, private readonly MoneyTrail $trail) {}

    public function index(Request $request): View
    {
        $institutionId = $this->institution();
        $period = ReportPeriod::fromRequest($request, 'year');
        $accounts = $this->accounts->all($institutionId);
        $result = $this->trail->result($institutionId, $period);

        return view('accounting.money.index', [
            'period' => $period,
            'places' => $this->trail->places($institutionId, $period),
            'accounts' => $accounts,
            'reasons' => $this->trail->reasons($institutionId, $period),
            'loans' => $this->trail->loans($institutionId, $period),
            'earned' => $result->where('type', 'Income'),
            'losses' => $result->where('type', 'Expense')->whereIn('code', MoneyTrail::LOSSES),
            'costs' => $result->where('type', 'Expense')->whereNotIn('code', MoneyTrail::LOSSES),
            'branches' => $this->trail->branches($institutionId, $period),
            'lost' => $this->trail->losses($period),
            'proof' => $this->trail->proof($institutionId, $period->end->toDateString()),
            'checked' => $this->lastChecked(),
            'unexplained' => BankStatementLine::whereDoesntHave('matches')->selectRaw('coa_id, COUNT(*) as entries')->groupBy('coa_id')->pluck('entries', 'coa_id'),
        ]);
    }

    /** Opening accounts, putting money in and moving it. */
    public function accounts(): View
    {
        $accounts = $this->accounts->all($this->institution());
        app(RateSource::class)->ready($this->institution());

        return view('accounting.money.accounts', [
            'accounts' => $accounts,
            'held' => $this->accounts->balances($accounts->pluck('coa_id')->all(), today()->toDateString()),
            'foreign' => $this->accounts->foreign($accounts->pluck('coa_id')->all(), today()->toDateString()), 'rates' => Currencies::rates($this->institution()),
            'moves' => MoneyMove::with(['from', 'to', 'creator'])->latest('id')->listing(),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'checked' => $this->lastChecked(),
            'staff' => User::where('institution_id', $this->institution())->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'mustBeThere' => MoneyAccounts::mustBeThere($this->institution()),
        ]);
    }

    /** @return Collection<int, BankReconciliation> The last finished check of each account. */
    private function lastChecked(): Collection
    {
        return BankReconciliation::where('reconciled', true)->orderBy('ended_at')->get()->keyBy('coa_id');
    }

    public function open(Request $request): RedirectResponse
    {
        $kind = $request->input('kind');
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(MoneyAccounts::CODES))],
            'name' => ['required', 'string', 'max:100', Rule::unique('coas', 'name')->where('institution_id', $this->institution())],
            'provider' => ['nullable', 'required_unless:kind,Cash', Rule::in(array_keys(MoneyPlaces::of((string) $kind)))],
            'account_number' => ['nullable', 'required_unless:kind,Cash', 'string', 'max:40'],
            'currency' => ['nullable', Rule::in([Currencies::HOME, ...array_keys(Currencies::rates($this->institution()))]), ...($kind === 'Mobile_Money' ? [Rule::in([Currencies::HOME])] : [])],
            'branch_id' => ['nullable', Tenant::exists('branches')],
        ], ['name.unique' => 'There is already an account with this name.'], ['provider' => 'bank or network', 'account_number' => 'account number']);
        $data['currency'] ??= Currencies::HOME;
        $account = $this->accounts->open($this->institution(), $data, $request->user());

        return back()->with('success', $account->name.' is ready. Now put the money it holds into it.');
    }

    public function main(BankAccount $account): RedirectResponse
    {
        $this->accounts->makeMain($account);

        return back()->with('success', $account->name.' is now used first.');
    }

    public function state(BankAccount $account): RedirectResponse
    {
        $account->isOpen() ? $this->accounts->close($account) : $this->accounts->reopen($account);

        return back()->with('success', $account->name.($account->fresh()->isOpen() ? ' is open again.' : ' is closed.'));
    }

    public function moveIn(Request $request): RedirectResponse
    {
        return $this->store($request, MoneyMove::IN);
    }

    public function moveOut(Request $request): RedirectResponse
    {
        return $this->store($request, MoneyMove::OUT);
    }

    public function between(Request $request): RedirectResponse
    {
        return $this->store($request, MoneyMove::BETWEEN);
    }

    private function store(Request $request, string $kind): RedirectResponse
    {
        $open = Rule::exists('bank_accounts', 'coa_id')->where('institution_id', $this->institution())->where('status', 'Active');
        $between = $kind === MoneyMove::BETWEEN;
        $data = $request->validate([
            'from_coa_id' => [Rule::requiredIf($kind !== MoneyMove::IN), 'nullable', $open],
            'to_coa_id' => [Rule::requiredIf($kind !== MoneyMove::OUT), 'nullable', 'different:from_coa_id', $open],
            'source' => [Rule::requiredIf(! $between), 'nullable', Rule::in(array_keys(MoneyMove::SOURCES))],
            'amount' => ['required', 'numeric', 'min:1', 'max:10000000000000'],
            'fee' => ['nullable', 'numeric', 'min:0'],
            'fx_amount' => ['nullable', 'numeric', 'min:0.01', 'max:10000000000000'],
            'moved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
        ], ['to_coa_id.different' => 'Choose two different accounts.'], ['from_coa_id' => 'account it leaves', 'to_coa_id' => 'account it goes into', 'source' => 'whose money it is', 'moved_on' => 'date']);
        if (! $between) {
            unset($data['fee'], $data[$kind === MoneyMove::IN ? 'from_coa_id' : 'to_coa_id']);
        }
        $currencies = BankAccount::whereIn('coa_id', array_filter([$data['from_coa_id'] ?? null, $data['to_coa_id'] ?? null]))->pluck('currency')->reject(fn (?string $currency) => ! $currency || $currency === Currencies::HOME)->unique();
        if ($currencies->count() > 1) {
            throw ValidationException::withMessages(['fx_amount' => 'Move it through an account in shillings first; one step has one exchange.']);
        }
        if ($currencies->isEmpty()) {
            unset($data['fx_amount']);
        } elseif (blank($data['fx_amount'] ?? null)) {
            throw ValidationException::withMessages(['fx_amount' => 'Write how many '.$currencies->first().' moved, and in shillings what they were bought or sold for.']);
        }
        $move = $this->accounts->move($this->institution(), [...$data, 'kind' => $kind], $request->user());

        return back()->with('success', $move->move_no.' is in the books. TZS '.number_format($move->amount).'.');
    }

    public function reverse(Request $request, MoneyMove $move): RedirectResponse
    {
        $this->accounts->reverse($move, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $request->user());

        return back()->with('success', $move->move_no.' was reversed.');
    }

    /** A petty cash box: who keeps it and how much it may hold. */
    public function petty(Request $request, BankAccount $account): RedirectResponse
    {
        abort_unless($account->kind === 'Cash', 422);
        $data = $request->validate(['float_limit' => ['nullable', 'numeric', 'min:1'], 'keeper_id' => ['nullable', 'required_with:float_limit', Tenant::exists('users')]], ['keeper_id.required_with' => 'Choose who answers for the money in it.']);
        $account->update($data['float_limit'] ?? null ? $data : ['float_limit' => null, 'keeper_id' => null]);
        AuditLog::record('UPDATE', $account, $account->coa?->code, $account->float_limit ? $account->name.' is petty cash of '.$account->keeper->name.', up to TZS '.number_format($account->float_limit) : $account->name.' is no longer petty cash');

        return back()->with('success', 'Saved.');
    }

    /** Brings a petty cash box back to its limit, so what was spent since is what is put in. */
    public function fill(Request $request, BankAccount $account): RedirectResponse
    {
        abort_unless($account->float_limit > 0 && $account->isOpen(), 422);
        $data = $request->validate([
            'from_coa_id' => ['required', Rule::notIn([$account->coa_id]), Rule::exists('bank_accounts', 'coa_id')->where('institution_id', $this->institution())->where('status', 'Active')->where('currency', Currencies::HOME)],
            'moved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'reference' => ['nullable', 'string', 'max:100'],
        ], [], ['from_coa_id' => 'account it leaves']);
        $amount = round($account->float_limit - $this->accounts->balance($account->coa_id), 2);
        if ($amount <= 0) {
            throw new \DomainException($account->name.' is full already.');
        }
        $move = $this->accounts->move($this->institution(), $data + ['kind' => MoneyMove::BETWEEN, 'to_coa_id' => $account->coa_id, 'amount' => $amount, 'note' => 'Petty cash filled up', 'branch_id' => $account->branch_id], $request->user());

        return back()->with('success', $account->name.' was filled up with TZS '.number_format($move->amount).'.');
    }

    /** Whether money may leave an account that does not have it. */
    public function rule(Request $request): RedirectResponse
    {
        $on = $request->boolean('must_be_there');
        InstitutionSetting::setValue($this->institution(), MoneyAccounts::SETTING, $on ? '1' : '0');
        AuditLog::record('UPDATE', Tenant::institution(), null, $on ? 'Money can leave only an account that has it' : 'Money can leave an account that does not have it');

        return back()->with('success', 'Saved.');
    }

    private function institution(): int
    {
        return Tenant::require();
    }
}
