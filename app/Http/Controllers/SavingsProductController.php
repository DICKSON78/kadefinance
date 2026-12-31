<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\FixedDeposit;
use App\Models\RecurringDeposit;
use App\Models\SavingsProduct;
use App\Models\SavingsProductRate;
use App\Services\DepositLaw;
use App\Services\SavingsRates;
use App\Support\DepositInterest;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SavingsProductController extends Controller
{
    public function index()
    {
        $products = SavingsProduct::withCount('accounts')->orderByDesc('id')->listing();

        return view('savings.products.index', compact('products'));
    }

    public function create()
    {
        return view('savings.products.create', ['product' => new SavingsProduct] + $this->places());
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $data['code'] = $request->code ?? 'SP-'.str_pad((SavingsProduct::withoutGlobalScopes()->max('id') ?? 0) + 1, 3, '0', STR_PAD_LEFT);
        $data['is_active'] = $request->boolean('is_active', true);
        $data['created_by'] = Auth::id();

        $steps = $this->steps($data);
        DB::transaction(fn () => SavingsProduct::create(Arr::except($data, 'steps'))->rateSteps()->createMany($steps));

        return redirect()->route('savings.products')
            ->with('success', 'Savings product created successfully.');
    }

    public function show(SavingsProduct $product): View
    {
        return view('savings.products.show', [
            'planned' => $product->rates()->whereDate('from_date', '>', today())->first(), 'past' => $product->rates()->whereDate('from_date', '<=', today())->get(),
            'product' => $product->load('keptIn')->loadCount(['accounts', 'accounts as active_accounts_count' => fn ($query) => $query->where('status', 'Active')])
                ->loadSum('accounts', 'balance'),
            'accounts' => $product->accounts()->with('client')->latest('id')->listing(),
            'running' => match ($product->type) {
                'fixed_deposit' => ['count' => FixedDeposit::where('product_id', $product->id)->whereIn('status', ['Active', 'Matured'])->count(), 'money' => (float) FixedDeposit::where('product_id', $product->id)->whereIn('status', ['Active', 'Matured'])->sum('principal_amount')],
                'recurring_deposit' => ['count' => RecurringDeposit::where('product_id', $product->id)->whereIn('status', ['Active', 'Matured'])->count(), 'money' => (float) RecurringDeposit::where('product_id', $product->id)->sum('balance')],
                default => null,
            },
            'deposits' => $product->type === 'savings' ? null : ($product->type === 'fixed_deposit' ? FixedDeposit::query() : RecurringDeposit::query())->where('product_id', $product->id)->with('client')->latest('id')->listing(),
        ]);
    }

    public function edit(SavingsProduct $product)
    {
        return view('savings.products.create', ['product' => $product, 'editing' => true] + $this->places());
    }

    /** Take back a new rate that has not begun. */
    public function cancelRate(SavingsProduct $product, SavingsRates $rates): RedirectResponse
    {
        try {
            $rates->cancel($product);
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'The new rate will not begin.');
    }

    /** @return array<string, mixed> Bank accounts that can hold compulsory savings, and what the law asks of this institution. */
    private function places(): array
    {
        return ['banks' => BankAccount::where('institution_id', Tenant::currentId())->where('kind', 'Bank')->where('status', 'Active')->orderBy('name')->get(['id', 'name']), 'onlyCompulsory' => app(DepositLaw::class)->onlyCompulsory((int) Tenant::currentId())];
    }

    public function update(Request $request, SavingsProduct $product, SavingsRates $rates): RedirectResponse
    {
        $data = $this->validateData($request);
        $data['is_active'] = $request->boolean('is_active', true);
        $steps = $this->steps($data);
        // Rates of savings begin on a day and are told to the savers; a deposit keeps the rate it was given.
        $isSavings = $product->type === 'savings';
        $from = CarbonImmutable::parse($request->validate(['rate_from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today']])['rate_from'] ?? today());
        try {
            $new = DB::transaction(function () use ($product, $data, $steps, $isSavings, $from, $rates): ?SavingsProductRate {
                $new = $isSavings ? $rates->change($product, (float) $data['interest_rate'], (float) $data['overdraft_rate'], $from, (int) Auth::id()) : null;
                $product->refresh()->update(Arr::except($data, ['steps', ...($isSavings ? ['interest_rate', 'overdraft_rate', 'type'] : ['type'])]));
                // Deposits already open keep the rate they were given.
                $product->rateSteps()->delete();
                $product->rateSteps()->createMany($steps);

                return $new;
            });
        } catch (\DomainException $e) {
            return back()->withErrors(['rate_from' => $e->getMessage()])->withInput();
        }

        return redirect()->route('savings.products')
            ->with('success', 'Product updated successfully.'.($new ? ' The new rate begins on '.$new->from_date->format('d M Y').', and '.$new->told.' saver(s) will be told.' : ''));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{from_days: int, from_amount: float, rate: float}>
     */
    private function steps(array $data): array
    {
        return collect($data['steps'] ?? [])->filter(fn (array $step) => filled($step['rate'] ?? null))
            ->map(fn (array $step) => ['from_days' => (int) ($step['from_days'] ?? 0), 'from_amount' => (float) ($step['from_amount'] ?? 0), 'rate' => (float) $step['rate']])
            ->unique(fn (array $step) => $step['from_days'].'|'.$step['from_amount'])->values()->all();
    }

    /** @return array<string, mixed> */
    private function validateData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50', Tenant::unique('savings_products')->ignore($request->route('product'))],
            'type' => ['nullable', 'in:savings,fixed_deposit,recurring_deposit'],
            'interest_rate' => ['required', 'numeric', 'min:0'],
            'interest_frequency' => ['nullable', 'in:monthly,daily,annually'],
            'interest_posting_frequency' => ['nullable', 'in:monthly,quarterly,annually'],
            'min_balance' => ['nullable', 'numeric', 'min:0'],
            'min_balance_for_interest' => ['nullable', 'numeric', 'min:0'],
            'min_deposit' => ['nullable', 'numeric', 'min:0'],
            'min_withdrawal' => ['nullable', 'numeric', 'min:0'],
            'max_withdrawal_per_day' => ['nullable', 'numeric', 'min:0'],
            'withdrawal_limit_count' => ['nullable', 'integer', 'min:0'],
            'lock_in_period_days' => ['nullable', 'integer', 'min:0'],
            'days_in_year' => ['nullable', 'integer'],
            'min_days' => ['nullable', 'integer', 'min:1'],
            'max_days' => ['nullable', 'integer', 'gte:min_days'],
            'compounding' => ['nullable', Rule::in(array_keys(DepositInterest::COMPOUNDING))],
            'early_cut' => ['nullable', 'numeric', 'between:0,100'],
            'early_rate' => ['nullable', 'in:agreed,held'],
            'overdraft_max' => ['nullable', 'numeric', 'min:0'],
            'overdraft_rate' => ['nullable', 'numeric', 'between:0,100'],
            'dormant_days' => ['nullable', 'integer', 'min:1', 'max:36500'],
            'unclaimed_days' => ['nullable', 'integer', 'min:365', 'max:36500'],
            'is_compulsory' => ['nullable', 'boolean'],
            'kept_in_id' => ['nullable', Rule::exists('bank_accounts', 'id')->where('institution_id', Tenant::currentId())],
            'grace_days' => ['nullable', 'integer', 'between:0,365'],
            'missed_fee' => ['nullable', 'numeric', 'min:0'],
            'steps' => ['nullable', 'array', 'max:30'],
            'steps.*.from_days' => ['nullable', 'integer', 'min:0'],
            'steps.*.from_amount' => ['nullable', 'numeric', 'min:0'],
            'steps.*.rate' => ['nullable', 'numeric', 'between:0,100'],
        ]);
        foreach (['early_cut' => 0, 'early_rate' => 'agreed', 'compounding' => 'none', 'overdraft_max' => 0, 'overdraft_rate' => 0, 'grace_days' => 0, 'missed_fee' => 0] as $field => $usual) {
            $data[$field] ??= $usual;
        }
        $data['posts_itself'] = $request->boolean('posts_itself');
        $data['is_compulsory'] = ($data['type'] ?? 'savings') === 'savings' && $request->boolean('is_compulsory');
        $data['kept_in_id'] = $data['is_compulsory'] ? $data['kept_in_id'] ?? null : null;

        return $data;
    }
}
