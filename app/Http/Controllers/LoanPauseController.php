<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Loan;
use App\Models\LoanPause;
use App\Models\LoanProduct;
use App\Models\Region;
use App\Services\ListCards;
use App\Services\RepaymentService;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** A time with nothing to pay, for one borrower or for everyone hit by the same flood, drought or closed season. */
class LoanPauseController extends Controller
{
    public function __construct(private readonly RepaymentService $repayments) {}

    public function index(Request $request): View
    {
        $filter = $request->only('product_id', 'branch_id', 'region_id');

        return view('loans.pauses', ['cards' => app(ListCards::class)->pauses(),
            'filter' => $filter,
            'count' => $request->boolean('look') ? $this->matching($filter)->count() : null,
            'products' => LoanProduct::orderBy('name')->pluck('name', 'id'), 'branches' => Branch::orderBy('name')->pluck('name', 'id'), 'regions' => Region::orderBy('name')->pluck('name', 'id'),
            'pauses' => LoanPause::with('loan.client')->latest('id')->listing(),
        ]);
    }

    public function store(Request $request, Loan $loan): RedirectResponse
    {
        $data = $this->validated($request, $loan);
        try {
            $pause = $this->repayments->pause(new LoanPause($data + ['loan_id' => $loan->id]), $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'Payments are paused for '.$pause->describe().'.');
    }

    /** All the loans of a product, a branch or a region at once. One that cannot be paused is named and left as it was. */
    public function storeMany(Request $request): RedirectResponse
    {
        $filter = $request->validate(['product_id' => ['nullable', Tenant::exists('loan_products')], 'branch_id' => ['nullable', Tenant::exists('branches')], 'region_id' => ['nullable', 'exists:regions,id']]);
        $data = $this->validated($request) + ['batch' => (string) Str::uuid()];
        $done = 0;
        $left = [];
        DB::transaction(function () use ($filter, $data, $request, &$done, &$left): void {
            foreach ($this->matching($filter)->lazyById(200) as $loan) {
                try {
                    $this->repayments->pause(new LoanPause($data + ['loan_id' => $loan->id]), $request->user()->id);
                    $done++;
                } catch (\DomainException) {
                    $left[] = $loan->loan_no;
                }
            }
        });
        if ($done === 0) {
            return back()->withInput()->withErrors(['general' => 'No loan has an installment due from that day on.']);
        }

        return redirect()->route('loans.pauses')->with('success', "Payments are paused on {$done} ".Str::plural('loan', $done).'.'.($left ? ' Nothing falls due from that day on for: '.implode(', ', array_slice($left, 0, 20)).(count($left) > 20 ? ' and '.(count($left) - 20).' more' : '').'.' : ''));
    }

    public function cancel(Request $request, LoanPause $pause): RedirectResponse
    {
        try {
            $this->repayments->cancelPause($pause, $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'The pause is taken back and the old dates apply again.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Loan $loan = null): array
    {
        $data = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.today()->subMonths(3)->toDateString(), 'before_or_equal:'.today()->addYear()->toDateString(), ...($loan?->disbursement_date ? ['after_or_equal:'.$loan->disbursement_date->toDateString()] : [])],
            'unit' => ['required', Rule::in(LoanPause::UNITS)],
            'length' => ['required', 'integer', 'min:1', 'max:'.(['days' => 366, 'weeks' => 52, 'months' => 12][$request->input('unit')] ?? 12)],
            'interest' => ['required', Rule::in([LoanPause::FREE, LoanPause::CHARGED])],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        return $data + ['distress' => $request->boolean('distress')];
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return Builder<Loan>
     */
    private function matching(array $filter): Builder
    {
        return Loan::query()->whereIn('status', ['Disbursed', 'Active'])
            ->when($filter['product_id'] ?? null, fn ($query, $id) => $query->where('product_id', $id))
            ->when($filter['branch_id'] ?? null, fn ($query, $id) => $query->where('branch_id', $id))
            ->when($filter['region_id'] ?? null, fn ($query, $id) => $query->whereHas('client', fn ($client) => $client->where('region_id', $id)));
    }
}
