<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\SavingsAccount;
use App\Models\ShareAccount;
use App\Models\ShareMovement;
use App\Models\ShareProduct;
use App\Services\Shares;
use App\Support\Csv;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Shares that members own. */
class ShareController extends Controller
{
    public const METHODS = ['Cash' => 'Cash', 'Bank' => 'Bank', 'Mobile_Money' => 'Mobile Money', 'Savings' => 'Their savings'];

    public function __construct(private readonly Shares $shares) {}

    public function index(Request $request): View|StreamedResponse
    {
        $products = ShareProduct::with('prices')->withSum('accounts', 'shares')->withSum('accounts', 'paid_in')->withCount(['accounts' => fn ($accounts) => $accounts->where('shares', '>', 0)])->orderBy('name')->get();
        $accounts = ShareAccount::with(['client.branch', 'product.prices'])->when($request->query('product'), fn ($query, $product) => $query->where('share_product_id', $product))->orderByDesc('shares')->orderBy('id');
        if ($request->query('export') === 'csv') {
            $held = $products->pluck('accounts_sum_shares', 'id');
            $lines = [['Account', 'Client number', 'Member', 'Branch', 'Shares of', 'Shares', 'Part %', 'Paid in']];
            foreach ($accounts->lazy(200) as $account) {
                $lines[] = [$account->account_no, $account->client?->client_no, $account->client?->full_name, $account->client?->branch?->name, $account->product->name, $account->shares, $held[$account->share_product_id] ? round($account->shares / $held[$account->share_product_id] * 100, 2) : 0, $account->paid_in];
            }

            return Csv::download('share-register-'.today()->toDateString().'.csv', $lines);
        }
        $canBuy = $request->user()->can('savings.transact');

        return view('savings.shares.index', [
            'products' => $products, 'accounts' => $accounts->paginate(25)->withQueryString(),
            'clients' => $canBuy ? Client::where('is_active', true)->orderBy('first_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'client_no']) : collect(),
            'savings' => $canBuy ? SavingsAccount::where('status', 'Active')->get(['id', 'client_id', 'account_no', 'balance'])->groupBy('client_id') : collect(),
        ]);
    }

    public function show(ShareAccount $account): View
    {
        return view('savings.shares.show', [
            'account' => $account->load(['client', 'product.prices', 'savingsAccount', 'dividendLines.dividend']), 'movements' => $account->movements()->with('author')->latest('id')->get(), 'free' => $this->shares->free($account),
            'price' => $account->product->priceOn(today()), 'savings' => SavingsAccount::where('client_id', $account->client_id)->where('status', 'Active')->get(['id', 'account_no', 'balance']),
        ]);
    }

    public function buy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'share_product_id' => ['required', Tenant::exists('share_products')], 'client_id' => ['required', Tenant::exists('clients')], 'shares' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'moved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'payment_method' => ['required', Rule::in(array_keys(self::METHODS))], 'savings_account_id' => ['nullable', 'required_if:payment_method,Savings', Tenant::exists('savings_accounts')],
        ], ['savings_account_id.required_if' => 'Choose the savings that pay.']);
        try {
            $movement = $this->shares->buy(ShareProduct::findOrFail($data['share_product_id']), Client::findOrFail($data['client_id']), (int) $data['shares'], CarbonImmutable::parse($data['moved_on']), $data['payment_method'], isset($data['savings_account_id']) ? SavingsAccount::findOrFail($data['savings_account_id']) : null, $request->user()->id);
        } catch (\DomainException $problem) {
            return back()->withInput()->withErrors(['general' => $problem->getMessage()]);
        }

        return redirect()->route('savings.shares.show', $movement->share_account_id)->with('success', number_format($movement->shares).' shares for TZS '.number_format($movement->amount + $movement->fee).'.');
    }

    public function sell(Request $request, ShareAccount $account): RedirectResponse
    {
        $data = $request->validate(['shares' => ['required', 'integer', 'min:1'], 'payment_method' => ['required', Rule::in(array_keys(self::METHODS))]]);

        return $this->attempt(function () use ($account, $data, $request): string {
            $movement = $this->shares->sell($account, (int) $data['shares'], $data['payment_method'], $request->user()->id);

            return number_format($movement->shares).' shares given back. The member gets TZS '.number_format($movement->amount - $movement->fee).'.';
        });
    }

    public function reverse(Request $request, ShareMovement $movement): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);

        return $this->attempt(function () use ($movement, $data, $request): string {
            $this->shares->reverse($movement, $data['reason'], $request->user()->id);

            return 'Reversed.';
        });
    }

    /** Where dividends go. */
    public function savings(Request $request, ShareAccount $account): RedirectResponse
    {
        $data = $request->validate(['savings_account_id' => ['nullable', Tenant::exists('savings_accounts')]]);

        return $this->attempt(function () use ($account, $data): string {
            $savings = isset($data['savings_account_id']) ? SavingsAccount::findOrFail($data['savings_account_id']) : null;
            $this->shares->ensureOwn($account->client_id, $savings);
            $account->update(['savings_account_id' => $savings?->id]);

            return 'Saved.';
        });
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $data = $this->productData($request);
        $price = $request->validate(['price' => ['required', 'numeric', 'min:1']])['price'];
        $product = DB::transaction(function () use ($data, $price): ShareProduct {
            $product = ShareProduct::create([...$data, 'institution_id' => Tenant::currentId(), 'is_active' => true]);
            // Shares sold before today can be written down too.
            $product->prices()->create(['starts_on' => '2000-01-01', 'price' => $price]);

            return $product;
        });
        AuditLog::record('CREATE', $product, $product->name, 'Shares added at TZS '.number_format((float) $price));

        return back()->with('success', 'Saved.');
    }

    public function updateProduct(Request $request, ShareProduct $product): RedirectResponse
    {
        $data = $this->productData($request, $product);
        $sold = (int) ShareAccount::where('share_product_id', $product->id)->sum('shares');
        if ($data['total_shares'] < $sold) {
            return back()->withErrors(['general' => 'Members already have '.number_format($sold).' of these shares.']);
        }
        $product->update([...$data, 'is_active' => $request->boolean('is_active')]);
        AuditLog::record('UPDATE', $product, $product->name, 'Shares changed');

        return back()->with('success', 'Saved.');
    }

    public function price(Request $request, ShareProduct $product): RedirectResponse
    {
        $data = $request->validate(['starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'], 'price' => ['required', 'numeric', 'min:1']]);
        $row = $product->prices()->whereDate('starts_on', $data['starts_on'])->first() ?? $product->prices()->make(['starts_on' => $data['starts_on']]);
        $row->fill(['price' => $data['price']])->save();
        AuditLog::record('UPDATE', $product, $product->name, 'One share costs TZS '.number_format((float) $data['price']).' from '.$data['starts_on']);

        return back()->with('success', 'The new price starts on '.$row->starts_on->format('d M Y').'.');
    }

    /** @return array<string, mixed> */
    private function productData(Request $request, ?ShareProduct $product = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('share_products')->where('institution_id', Tenant::currentId())->ignore($product)],
            'total_shares' => ['required', 'integer', 'min:1', 'max:1000000000000'], 'min_shares' => ['required', 'integer', 'min:1'], 'max_shares' => ['nullable', 'integer', 'gte:min_shares'],
            'lock_days' => ['nullable', 'integer', 'between:0,36500'], 'dividend_days' => ['nullable', 'integer', 'between:0,366'], 'buy_fee_pct' => ['nullable', 'numeric', 'between:0,50'], 'sell_fee_pct' => ['nullable', 'numeric', 'between:0,50'],
        ]);

        return [...$data, 'lock_days' => $data['lock_days'] ?? 0, 'dividend_days' => $data['dividend_days'] ?? 0, 'buy_fee_pct' => $data['buy_fee_pct'] ?? 0, 'sell_fee_pct' => $data['sell_fee_pct'] ?? 0, 'dividends_for_inactive' => $request->boolean('dividends_for_inactive'), 'keep_while_loan' => $request->boolean('keep_while_loan')];
    }

    private function attempt(callable $work): RedirectResponse
    {
        try {
            return back()->with('success', $work());
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()]);
        }
    }
}
