<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Guarantor;
use App\Models\Loan;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** People who borrow together: each of them owes the whole loan. */
class CoBorrowerController extends Controller
{
    public function store(Request $request, Loan $loan): RedirectResponse
    {
        abort_unless(in_array($loan->status, ['Pending', 'Approved'], true), 403, 'The loan is already paid out.');
        $data = $request->validate(['client_id' => ['required', Tenant::exists('clients')->where('is_active', true)], 'relationship' => ['nullable', 'string', 'max:255']]);
        $client = Client::findOrFail($data['client_id']);
        if ($client->id === $loan->client_id || $loan->coBorrowers()->whereKey($client->id)->exists()) {
            return back()->withErrors(['general' => $client->full_name.' is already on this loan.']);
        }
        $digits = fn (?string $phone): string => substr((string) preg_replace('/\D/', '', (string) $phone), -9);
        if (collect([$loan->guarantor1, $loan->guarantor2])->filter()->contains(fn (Guarantor $one) => (filled($one->id_number) && $one->id_number === $client->id_number) || (filled($one->phone) && $digits($one->phone) === $digits($client->phone)))) {
            return back()->withErrors(['general' => $client->full_name.' already guarantees this loan.']);
        }
        $loan->coBorrowers()->attach($client->id, ['relationship' => $data['relationship'] ?? null]);
        AuditLog::record('UPDATE', $loan, $loan->loan_no, $client->full_name.' borrows together with '.$loan->client?->full_name);

        return back()->with('success', $client->full_name.' is added.');
    }

    public function destroy(Loan $loan, Client $client): RedirectResponse
    {
        abort_unless(in_array($loan->status, ['Pending', 'Approved'], true), 403, 'The loan is already paid out.');
        $loan->coBorrowers()->detach($client->id);
        AuditLog::record('UPDATE', $loan, $loan->loan_no, $client->full_name.' no longer borrows together');

        return back()->with('success', $client->full_name.' is removed.');
    }
}
