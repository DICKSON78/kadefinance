<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Institution;
use App\Models\RecurringDeposit;
use App\Models\RecurringDepositInstallment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RecurringDepositController extends Controller
{
    public function index(Request $request)
    {
        $query = RecurringDeposit::with(['client']);

        if ($request->filled('search')) {
            $query->where('deposit_no', 'like', "%{$request->search}%")
                ->orWhereHas('client', fn ($q) => $q->where('first_name', 'like', "%{$request->search}%"));
        }

        $stats = [
            'total' => RecurringDeposit::count(),
            'active' => RecurringDeposit::where('status', 'Active')->count(),
            'balance' => RecurringDeposit::sum('balance'),
        ];

        $deposits = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('savings.recurring_deposits.index', compact('deposits', 'stats'));
    }

    public function create()
    {
        $clients = Client::where('is_active', true)->orderBy('first_name')->get();
        return view('savings.recurring_deposits.create', compact('clients'))->with('deposit', new RecurringDeposit);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'client_id' => ['required', 'exists:clients,id'],
            'installment_amount' => ['required', 'numeric', 'min:1000'],
            'total_installments' => ['required', 'integer', 'min:3'],
            'interest_rate' => ['required', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
        ]);

        $institution = \App\Support\Tenant::institution();
        $start = Carbon::parse($data['start_date'] ?? now());

        $deposit = RecurringDeposit::create([
            'deposit_no' => 'RD-' . str_pad((RecurringDeposit::max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT),
            'client_id' => $data['client_id'],
            'installment_amount' => $data['installment_amount'],
            'interest_rate' => $data['interest_rate'],
            'installment_frequency' => 'monthly',
            'total_installments' => $data['total_installments'],
            'paid_installments' => 0,
            'balance' => 0,
            'start_date' => $start->toDateString(),
            'maturity_date' => $start->copy()->addMonths($data['total_installments'])->toDateString(),
            'status' => 'Active',
            'institution_id' => $institution?->id,
            'created_by' => Auth::id(),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CREATE',
            'entity_type' => 'RecurringDeposit',
            'entity_id' => $deposit->id,
            'entity_code' => $deposit->deposit_no,
            'summary' => 'Opened recurring deposit',
            'institution_id' => $institution?->id,
        ]);

        return redirect()->route('savings.recurring_deposits.show', $deposit)
            ->with('success', 'Recurring deposit opened: ' . $deposit->deposit_no);
    }

    public function show(RecurringDeposit $deposit)
    {
        $deposit->load(['client', 'installments']);
        return view('savings.recurring_deposits.show', compact('deposit'));
    }
}