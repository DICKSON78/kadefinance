<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Insurance\Policy;
use App\Models\Lead;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Services\Campaigns;
use App\Services\Recoveries;
use App\Services\RepaymentService;
use App\Services\SavingsService;
use App\Services\SubscriptionService;
use App\Services\Webhooks;
use App\Support\ApiShape;
use App\Support\Identity;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** What other systems can ask and do. Records are named by the numbers people see, never by the ids of our tables. */
class ApiController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        $token = $request->attributes->get('api_token');

        return response()->json(['data' => ['institution' => Tenant::institution()->name, 'key' => $token->name, 'may' => $token->permissions, 'expires_at' => $token->expires_at?->toIso8601String()]]);
    }

    public function clients(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search'));

        return $this->page($request, Client::query()->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any->where('client_no', $search)->orWhere('phone', $search)
            ->orWhereLike('first_name', "%{$search}%")->orWhereLike('last_name', "%{$search}%"))), ApiShape::client(...));
    }

    public function client(string $number): JsonResponse
    {
        return response()->json(['data' => ApiShape::client(Client::where('client_no', $number)->firstOrFail())]);
    }

    public function storeClient(Request $request, SubscriptionService $plans, Webhooks $webhooks): JsonResponse
    {
        $this->lendersOnly();
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:255'], 'middle_name' => ['nullable', 'string', 'max:255'], 'last_name' => ['required', 'string', 'max:255'], 'gender' => ['required', 'in:Male,Female'],
            'phone' => ['required', ...Identity::phoneRules()], 'email' => ['nullable', 'email', 'max:255'], 'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'id_type' => ['nullable', 'string', 'max:255'], 'id_number' => ['nullable', 'string', 'max:255', Identity::oneClient()], 'address' => ['nullable', 'string', 'max:255'], 'occupation' => ['nullable', 'string', 'max:255'],
        ]);
        $institution = Tenant::institution();
        $plans->ensureCapacity($institution, 'clients_limit');
        $client = Client::create($data + ['client_no' => Client::nextNumber($institution), 'institution_id' => $institution->id, 'is_active' => true]);
        AuditLog::record('CREATE', $client, $client->client_no, 'Created client '.$client->full_name.' through the API');
        app(Campaigns::class)->happened('client.created', $client);
        $webhooks->tell($institution->id, 'client.created', fn (): array => ['client' => ApiShape::client($client)]);

        return response()->json(['data' => ApiShape::client($client)], 201);
    }

    public function products(Request $request): JsonResponse
    {
        return $this->page($request, LoanProduct::where('is_active', true), ApiShape::product(...));
    }

    public function loans(Request $request): JsonResponse
    {
        $request->validate(['updated_since' => ['nullable', 'date']]);

        return $this->page($request, Loan::with('client', 'product')->when($request->query('status'), fn (Builder $query, $status) => $query->where('status', $status))
            ->when($request->query('client_no'), fn (Builder $query, $number) => $query->whereHas('client', fn (Builder $client) => $client->where('client_no', $number)))
            ->when($request->query('updated_since'), fn (Builder $query, $since) => $query->where('updated_at', '>=', Carbon::parse($since)->setTimezone(config('app.timezone')))), fn (Loan $loan): array => ApiShape::loan($loan));
    }

    public function loan(string $number): JsonResponse
    {
        return response()->json(['data' => ApiShape::loan($this->findLoan($number), withSchedule: true)]);
    }

    /** What clears the loan on a day. */
    public function payoff(Request $request, string $number, RepaymentService $repayments, Recoveries $recoveries): JsonResponse
    {
        $on = Carbon::parse($request->validate(['on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today']])['on'] ?? today());
        $loan = $this->findLoan($number);
        $amount = match ($loan->status) {
            'Disbursed', 'Active' => $repayments->payoffAmount($loan, $on),
            'Written_Off' => $recoveries->left($loan),
            default => 0.0,
        };

        return response()->json(['data' => ['loan_no' => $loan->loan_no, 'on' => $on->toDateString(), 'amount' => $amount]]);
    }

    public function payments(Request $request, string $number): JsonResponse
    {
        return $this->page($request, $this->findLoan($number)->repayments()->withoutGlobalScope('not_reversed')->getQuery(), ApiShape::payment(...));
    }

    /** Money another system has already collected. Cash is left out: it belongs to a cashier's drawer. */
    public function storePayment(Request $request, string $number, RepaymentService $repayments, Recoveries $recoveries): JsonResponse
    {
        $loan = $this->findLoan($number);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000000000'], 'method' => ['required', 'in:Bank,Mobile_Money'], 'reference' => ['required', 'string', 'max:100'],
            'paid_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', ...($loan->disbursement_date ? ['after_or_equal:'.$loan->disbursement_date->toDateString()] : [])],
        ]);
        $on = Carbon::parse($data['paid_on'] ?? today());
        $userId = $request->user()->id;

        try {
            $payment = match ($loan->status) {
                'Disbursed', 'Active' => ApiShape::payment($repayments->record($loan, (float) $data['amount'], $on, $data['method'], $data['reference'], $userId, links: ['reference' => $data['reference']])),
                'Written_Off' => ApiShape::recovery($recoveries->record($loan, (float) $data['amount'], $on, $data['method'], $data['reference'], $userId)),
                default => throw new \DomainException('This loan does not take payments: it is '.strtolower(str_replace('_', ' ', $loan->status)).'.'),
            };
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        return response()->json(['data' => $payment + ['loan' => ApiShape::loan($loan->refresh())]], 201);
    }

    public function savings(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('savings.view'), 403, 'The owner of this key may not see savings.');

        return $this->page($request, SavingsAccount::with('client', 'product')->when($request->query('client_no'), fn (Builder $query, $number) => $query->whereHas('client', fn (Builder $client) => $client->where('client_no', $number))), ApiShape::savings(...));
    }

    public function savingsAccount(string $number): JsonResponse
    {
        return response()->json(['data' => ApiShape::savings($this->findSavings($number))]);
    }

    public function savingsMovements(Request $request, string $number): JsonResponse
    {
        return $this->page($request, SavingsTransaction::where('savings_account_id', $this->findSavings($number)->id), ApiShape::savingsMovement(...));
    }

    /** Savings another system has already collected. Cash is left out, as with loan payments. */
    public function storeDeposit(Request $request, string $number, SavingsService $savings): JsonResponse
    {
        $account = $this->findSavings($number);
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:'.max(500, (float) $account->product?->min_deposit), 'max:1000000000000'],
            'method' => ['required', 'in:Bank,Mobile_Money'], 'reference' => ['required', 'string', 'max:100'],
        ]);

        try {
            $deposit = $savings->deposit($account, (float) $data['amount'], $data['method'], 'Deposit, reference '.$data['reference'], $request->user()->id, ['payer_reference' => $data['reference']]);
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        return response()->json(['data' => ApiShape::savingsMovement($deposit) + ['account' => ApiShape::savings($account->refresh())]], 201);
    }

    public function branches(Request $request): JsonResponse
    {
        return $this->page($request, Branch::where('is_active', true), ApiShape::branch(...));
    }

    /** Somebody who asked for a loan on a website or in another system. A person here calls them. */
    public function storeLead(Request $request): JsonResponse
    {
        $this->lendersOnly();
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:255'], 'last_name' => ['required', 'string', 'max:255'], 'phone' => ['required', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:255'],
            'amount' => ['nullable', 'numeric', 'min:1000', 'max:100000000000'], 'tenor' => ['nullable', 'integer', 'min:1', 'max:600'], 'purpose' => ['nullable', 'string', 'max:255'],
            'product' => ['nullable', 'string', Tenant::exists('loan_products', 'code')], 'branch' => ['nullable', 'string', Tenant::exists('branches', 'code')],
        ]);
        $lead = Lead::create([
            ...Arr::except($data, ['product', 'branch']), 'source' => 'Web', 'status' => 'New', 'institution_id' => Tenant::idForCreate(), 'created_by' => $request->user()->id,
            'product_id' => isset($data['product']) ? LoanProduct::where('code', $data['product'])->value('id') : null,
            'branch_id' => isset($data['branch']) ? Branch::where('code', $data['branch'])->value('id') : null,
        ]);
        AuditLog::record('CREATE', $lead, $lead->phone, 'New lead '.$lead->full_name.' through the API');

        return response()->json(['data' => ApiShape::lead($lead->load('product', 'branch'))], 201);
    }

    /** To check whether a vehicle or a person is covered. */
    public function policies(Request $request): JsonResponse
    {
        abort_unless(Tenant::institution()->isInsurer() && $request->user()->can('ins.view'), 404);

        return $this->page($request, Policy::whereNotNull('policy_no')->with('customer', 'product', 'items', 'transactions', 'receipts')
            ->when($request->query('policy_no'), fn (Builder $query, $number) => $query->where('policy_no', $number))
            ->when($request->query('identifier'), fn (Builder $query, $identifier) => $query->whereHas('items', fn (Builder $item) => $item->where('identifier', $identifier))), ApiShape::policy(...));
    }

    private function findLoan(string $number): Loan
    {
        return Loan::with('client', 'product')->where('loan_no', $number)->firstOrFail();
    }

    private function findSavings(string $number): SavingsAccount
    {
        abort_unless(request()->user()->can('savings.view'), 403, 'The owner of this key may not see savings.');

        return SavingsAccount::with('client', 'product')->where('account_no', $number)->firstOrFail();
    }

    private function lendersOnly(): void
    {
        abort_if(Tenant::institution()->isInsurer(), 404);
    }

    /** @param  callable(mixed): array<string, mixed>  $shape */
    private function page(Request $request, Builder $query, callable $shape): JsonResponse
    {
        $page = $query->orderBy($query->getModel()->getQualifiedKeyName())->paginate(min(100, max(1, $request->integer('per_page', 25))));

        return response()->json(['data' => collect($page->items())->map($shape)->all(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total()]);
    }
}
