<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Center;
use App\Models\Client;
use App\Models\District;
use App\Models\Guarantor;
use App\Models\Institution;
use App\Models\Region;
use App\Models\Sector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ClientController extends Controller
{
    public function index(Request $request)
    {
        $query = Client::with(['institution', 'branch']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('middle_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('client_no', 'like', "%{$search}%")
                    ->orWhere('id_number', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        $stats = [
            'total' => Client::count(),
            'active' => Client::where('is_active', true)->count(),
            'male' => Client::where('gender', 'Male')->count(),
            'female' => Client::where('gender', 'Female')->count(),
        ];

        $clients = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('clients.index', compact('clients', 'stats'));
    }

    public function create()
    {
        return view('clients.create', ['client' => new Client]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data = $this->applyConsent($data);

        // Generate client number
        $lastId = Client::max('id') ?? 0;
        $institution = \App\Support\Tenant::institution();
        $institutionCode = $institution?->code ?? 'KADE';
        $data['client_no'] = 'CUS-' . $institutionCode . '-' . str_pad($lastId + 1, 5, '0', STR_PAD_LEFT);
        $data['institution_id'] = $institution?->id;
        $data['created_by'] = Auth::id();

        $client = Client::create($data);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CREATE',
            'entity_type' => 'Client',
            'entity_id' => $client->id,
            'entity_code' => $client->client_no,
            'summary' => 'Created client ' . $client->full_name,
            'institution_id' => $institution?->id,
        ]);

        return redirect()->route('clients.show', $client)
            ->with('success', 'Client ' . $client->full_name . ' registered successfully.');
    }

    public function show(Client $client)
    {
        $client->load([
            'loans' => fn ($q) => $q->orderByDesc('id'),
            'savingsAccounts',
            'groups',
            'centers',
            'fixedDeposits',
            'recurringDeposits',
        ]);

        $totalLoans = $client->loans->sum('applied_amount');
        $outstanding = $client->loans
            ->whereIn('status', ['Disbursed', 'Active'])
            ->sum(fn ($l) => $l->outstanding_balance);

        return view('clients.show', compact('client', 'totalLoans', 'outstanding'));
    }

    public function edit(Client $client)
    {
        return view('clients.edit', compact('client'));
    }

    public function update(Request $request, Client $client)
    {
        $data = $this->validated($request);
        $data = $this->applyConsent($data);
        $client->update($data);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'UPDATE',
            'entity_type' => 'Client',
            'entity_id' => $client->id,
            'entity_code' => $client->client_no,
            'summary' => 'Updated client ' . $client->full_name,
            'institution_id' => $client->institution_id,
        ]);

        return redirect()->route('clients.show', $client)
            ->with('success', 'Client information updated successfully.');
    }

    public function destroy(Client $client)
    {
        $client->delete();

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'DELETE',
            'entity_type' => 'Client',
            'entity_id' => $client->id,
            'summary' => 'Deleted client',
        ]);

        return redirect()->route('clients.index')
            ->with('success', 'Client deleted.');
    }

    private function validated(Request $request)
    {
        return $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'gender' => ['required', 'in:Male,Female'],
            'phone' => ['required', 'string', 'max:20'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'phone2' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'date_of_birth' => ['nullable', 'date'],
            'id_type' => ['nullable', 'string', 'max:255'],
            'id_number' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'region_id' => ['nullable', 'exists:regions,id'],
            'district_id' => ['nullable', 'exists:districts,id'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'employer' => ['nullable', 'string', 'max:255'],
            'sector_id' => ['nullable', 'exists:sectors,id'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'is_active' => ['nullable', 'boolean'],
            'marital_status' => ['nullable', 'in:Single,Married,Divorced,Widowed,Separated'],
            'dependents' => ['nullable', 'integer', 'min:0', 'max:50'],
            'monthly_income' => ['nullable', 'numeric', 'min:0'],
            'monthly_expenses' => ['nullable', 'numeric', 'min:0'],
            'estimated_assets' => ['nullable', 'numeric', 'min:0'],
            'other_loan_details' => ['nullable', 'string', 'max:500'],
            'is_pep' => ['nullable', 'boolean'],
            'consent_shared' => ['nullable', 'boolean'],
            'consent_date' => ['nullable', 'date'],
        ]);
    }

    private function applyConsent(array $data): array
    {
        $consented = (bool) ($data['consent_shared'] ?? false);
        if ($consented && empty($data['consent_date'])) {
            $data['consent_date'] = now()->toDateString();
        }
        if (! $consented) {
            $data['consent_date'] = null;
        }

        return $data;
    }
}