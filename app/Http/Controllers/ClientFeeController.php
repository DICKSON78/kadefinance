<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Charge;
use App\Models\ChargeApplication;
use App\Models\Client;
use App\Services\JournalPoster;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Fees of a client that belong to no loan and no account. They are income on the day they are paid. */
class ClientFeeController extends Controller
{
    public function __construct(private readonly JournalPoster $journals) {}

    public function store(Request $request, Client $client): RedirectResponse
    {
        $data = $request->validate(['charge_id' => ['required', Tenant::exists('charges')->where('module', 'client')->where('is_active', true)], 'payment_method' => ['nullable', 'in:Cash,Bank,Mobile_Money']]);
        $user = $request->user();
        abort_unless($user->can('loans.repay') || (! isset($data['payment_method']) && $user->can('clients.manage')), 403);
        $charge = Charge::findOrFail($data['charge_id']);
        if ((float) $charge->amount <= 0) {
            return back()->withErrors(['general' => 'This fee has no amount.']);
        }
        DB::transaction(function () use ($client, $charge, $data, $user): void {
            $fee = ChargeApplication::create(['institution_id' => $client->institution_id, 'charge_id' => $charge->id, 'reference_type' => 'client', 'reference_id' => $client->id, 'amount' => $charge->amount, 'status' => ChargeApplication::DUE, 'due_on' => today()->toDateString(), 'created_by' => $user->id]);
            AuditLog::record('CHARGE', $client, $client->client_no, $charge->name.' TZS '.number_format((float) $charge->amount));
            if (isset($data['payment_method'])) {
                $this->collect($fee, $client, $data['payment_method']);
            }
        });

        return back()->with('success', $charge->name.' is '.(isset($data['payment_method']) ? 'paid.' : 'to be paid.'));
    }

    public function pay(Request $request, ChargeApplication $fee): RedirectResponse
    {
        $client = $this->clientOf($fee);
        $method = $request->validate(['payment_method' => ['required', 'in:Cash,Bank,Mobile_Money']])['payment_method'];
        $done = DB::transaction(function () use ($fee, $client, $method): bool {
            $fee = ChargeApplication::whereKey($fee->id)->lockForUpdate()->firstOrFail();

            return $fee->status === ChargeApplication::DUE && $this->collect($fee, $client, $method);
        });

        return $done ? back()->with('success', 'The fee is paid.') : back()->withErrors(['general' => 'This fee is not waiting for a payment.']);
    }

    public function waive(Request $request, ChargeApplication $fee): RedirectResponse
    {
        $client = $this->clientOf($fee);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        if (ChargeApplication::whereKey($fee->id)->where('status', ChargeApplication::DUE)->update(['status' => 'Waived', 'waive_reason' => $reason, 'waived_by' => $request->user()->id]) === 0) {
            return back()->withErrors(['general' => 'This fee is not waiting for a payment.']);
        }
        AuditLog::record('WAIVE', $client, $client->client_no, $fee->charge->name.' TZS '.number_format((float) $fee->amount).': '.$reason);

        return back()->with('success', 'The fee is forgiven.');
    }

    private function collect(ChargeApplication $fee, Client $client, string $method): bool
    {
        // Whoever takes the money is the one it is counted with.
        $fee->update(['status' => 'Collected', 'collected_at' => now(), 'payment_method' => $method, 'created_by' => request()->user()->id]);
        $this->journals->post($this->journals->charge($fee, $client));

        return true;
    }

    private function clientOf(ChargeApplication $fee): Client
    {
        abort_unless($fee->reference_type === 'client', 404);

        return Client::findOrFail($fee->reference_id);
    }
}
