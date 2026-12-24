<?php

namespace App\Http\Controllers\Insurance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Insurance\Customer;
use App\Services\Insurance\Numbers;
use App\Support\Locations;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $customers = Customer::query()
            ->when($search !== '', fn ($query) => $query->where(fn ($any) => $any->whereLike('name', "%{$search}%")->orWhereLike('customer_no', "%{$search}%")->orWhereLike('phone', "%{$search}%")->orWhereLike('id_no', "%{$search}%")))
            ->when(in_array($request->query('kind'), ['Individual', 'Company'], true), fn ($query) => $query->where('kind', $request->query('kind')))
            ->withCount(['policies as in_force_count' => fn ($query) => $query->inForce()])
            ->with('region', 'district')->latest('id')->paginate(20)->withQueryString();

        return view('insurer.customers.index', [
            'customers' => $customers,
            'counts' => Customer::toBase()->selectRaw('kind, COUNT(*) as number')->where('institution_id', Tenant::currentId())->groupBy('kind')->pluck('number', 'kind'),
            'covered' => Customer::whereHas('policies', fn ($query) => $query->inForce())->count(),
        ]);
    }

    public function create(): View
    {
        return view('insurer.customers.form', ['customer' => new Customer(['kind' => 'Individual']), 'branches' => Branch::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $customer = DB::transaction(fn () => Customer::create([
            ...$data, 'customer_no' => Numbers::next('ins_customers', 'customer_no', 'CUS', Tenant::currentId()), 'created_by' => Auth::id(),
        ]));
        AuditLog::record('CREATE', $customer, $customer->customer_no, "Insurance customer {$customer->name} added");

        return redirect()->route('ins.customers.show', $customer)->with('success', "{$customer->name} added.");
    }

    public function show(Customer $customer): View
    {
        $customer->load(['policies' => fn ($query) => $query->with('product', 'transactions', 'receipts', 'claims.movements')->latest('id'), 'documents', 'branch']);

        return view('insurer.customers.show', ['customer' => $customer, 'claims' => $customer->policies->flatMap->claims->sortByDesc('loss_on')]);
    }

    public function edit(Customer $customer): View
    {
        return view('insurer.customers.form', ['customer' => $customer, 'branches' => Branch::orderBy('name')->get(['id', 'name'])]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $customer->update($this->validated($request, $customer));
        AuditLog::record('UPDATE', $customer, $customer->customer_no, "Insurance customer {$customer->name} changed");

        return redirect()->route('ins.customers.show', $customer)->with('success', 'Changes saved.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Customer $customer = null): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['Individual', 'Company'])],
            'name' => ['required', 'string', 'max:255'],
            'gender' => ['nullable', 'required_if:kind,Individual', Rule::in(['Female', 'Male'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'id_type' => ['nullable', Rule::in(Customer::ID_TYPES)],
            'id_no' => ['nullable', 'required_with:id_type', 'string', 'max:60', Rule::unique('ins_customers', 'id_no')->where('institution_id', Tenant::currentId())->where('id_type', $request->input('id_type'))->ignore($customer)],
            'tin_no' => ['nullable', 'string', 'max:30'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            ...Locations::rules($request, required: ['region', 'district']),
            'address' => ['nullable', 'string', 'max:255'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
        ]);

        return $data['kind'] === 'Company' ? [...$data, 'gender' => null, 'date_of_birth' => null] : [...$data, 'contact_person' => null];
    }
}
