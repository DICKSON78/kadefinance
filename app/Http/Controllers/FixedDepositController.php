<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\FixedDeposit;
use App\Services\JournalPoster;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class FixedDepositController extends Controller
{
    public function index(Request $request)
    {
        $query = FixedDeposit::with(['client']);

        if ($request->filled('search')) {
            $query->where('deposit_no', 'like', "%{$request->search}%")
                ->orWhereHas('client', fn ($q) => $q->where('first_name', 'like', "%{$request->search}%")
                    ->orWhere('last_name', 'like', "%{$request->search}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $stats = [
            'total' => FixedDeposit::count(),
            'active' => FixedDeposit::whereIn('status', ['Active', 'Matured'])->count(),
            'principal' => FixedDeposit::whereIn('status', ['Active', 'Matured'])->sum('principal_amount'),
            'expected_interest' => FixedDeposit::whereIn('status', ['Active', 'Matured'])->sum('expected_interest'),
        ];

        $deposits = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('savings.fixed_deposits.index', compact('deposits', 'stats'));
    }

    public function create()
    {
        $clients = Client::where('is_active', true)->orderBy('first_name')->get();

        return view('savings.fixed_deposits.create', compact('clients'))->with('deposit', new FixedDeposit);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'client_id' => ['required', Tenant::exists('clients')],
            'principal_amount' => ['required', 'numeric', 'min:5000'],
            'tenor_days' => ['required', 'integer', 'min:30'],
            'interest_rate' => ['required', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'auto_renewal' => ['nullable', 'boolean'],
        ]);

        $institution = Tenant::institution();
        $start = Carbon::parse($data['start_date'] ?? now());
        $maturity = $start->copy()->addDays($data['tenor_days']);
        // Simple interest
        $expectedInterest = round($data['principal_amount'] * $data['interest_rate'] / 100 * $data['tenor_days'] / 365, 0);

        $deposit = DB::transaction(function () use ($data, $request, $institution, $start, $maturity, $expectedInterest) {
            $deposit = FixedDeposit::create([
                'deposit_no' => 'FD-'.str_pad((FixedDeposit::withoutGlobalScopes()->max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT),
                'client_id' => $data['client_id'],
                'principal_amount' => $data['principal_amount'],
                'interest_rate' => $data['interest_rate'],
                'tenor_days' => $data['tenor_days'],
                'start_date' => $start->toDateString(),
                'maturity_date' => $maturity->toDateString(),
                'expected_interest' => $expectedInterest,
                'maturity_amount' => $data['principal_amount'] + $expectedInterest,
                'auto_renewal' => $request->boolean('auto_renewal', false),
                'status' => 'Active',
                'institution_id' => $institution?->id,
                'created_by' => Auth::id(),
            ]);

            $journals = app(JournalPoster::class);
            $journals->post($journals->fixedDepositOpened($deposit));

            return $deposit;
        });

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CREATE',
            'entity_type' => 'FixedDeposit',
            'entity_id' => $deposit->id,
            'entity_code' => $deposit->deposit_no,
            'summary' => 'Opened fixed deposit TZS '.number_format($data['principal_amount'], 2),
            'institution_id' => $institution?->id,
        ]);

        return redirect()->route('savings.fixed_deposits.show', $deposit)
            ->with('success', 'Fixed deposit opened: '.$deposit->deposit_no);
    }

    public function show(FixedDeposit $deposit)
    {
        $deposit->load(['client', 'product']);

        return view('savings.fixed_deposits.show', compact('deposit'));
    }

    public function close(Request $request, FixedDeposit $deposit)
    {
        abort_unless(in_array($deposit->status, ['Active', 'Matured']), 403, 'This deposit is already closed.');

        $earned = $deposit->interestEarnedBy(today());
        $isEarly = today()->lt($deposit->maturity_date);
        $data = $request->validate([
            'early_close_penalty' => ['nullable', 'numeric', 'min:0', 'max:'.($isEarly ? $earned : 0)],
        ]);
        $penalty = (float) ($data['early_close_penalty'] ?? 0);

        DB::transaction(function () use ($deposit, $earned, $penalty) {
            // Under a lock so a double click cannot pay the deposit out twice.
            $locked = FixedDeposit::whereKey($deposit->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, ['Active', 'Matured']), 403, 'This deposit is already closed.');

            $deposit->update([
                'status' => 'Closed',
                'closed_date' => today()->toDateString(),
                'early_close_penalty' => $penalty,
                'interest_paid' => $earned - $penalty,
            ]);

            $journals = app(JournalPoster::class);
            $journals->post($journals->fixedDepositClosed($deposit));
        });

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CLOSE',
            'entity_type' => 'FixedDeposit',
            'entity_id' => $deposit->id,
            'entity_code' => $deposit->deposit_no,
            'summary' => 'Closed fixed deposit, interest paid TZS '.number_format((float) $deposit->interest_paid, 2),
            'institution_id' => $deposit->institution_id,
        ]);

        return back()->with('success', 'Deposit closed. Pay the client TZS '.number_format($deposit->principal_amount + $deposit->interest_paid).'.');
    }
}
