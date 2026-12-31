<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\SavingsAccount;
use App\Services\Estates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The savings of clients who died. */
class EstateController extends Controller
{
    public function __construct(private readonly Estates $estates) {}

    public function show(Client $client): View|RedirectResponse
    {
        return $client->died_on ? view('savings.estate', ['client' => $client] + $this->estates->of($client)) : redirect()->route('clients.show', $client);
    }

    public function store(Request $request, Client $client): RedirectResponse
    {
        abort_if($client->died_on !== null, 409, 'This was already written.');
        $data = $request->validate(['died_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'death_certificate_no' => ['required', 'string', 'max:100']]);
        $this->estates->record($client, $data);

        return redirect()->route('savings.estate', $client)->with('success', 'Saved. Nothing moves on the accounts of this client any more.');
    }

    public function undo(Client $client): RedirectResponse
    {
        return $this->attempt(fn () => $this->estates->undo($client), 'Taken back. The client is active again.');
    }

    public function gather(Request $request, Client $client): RedirectResponse
    {
        return $this->attempt(fn () => $this->estates->gather($client, $request->user()->id), 'The deposits are now in the savings account.');
    }

    public function pay(Request $request, Client $client, SavingsAccount $account): RedirectResponse
    {
        $data = $request->validate([
            'estate_letter_no' => ['required', 'string', 'max:100'], 'ways' => ['required', 'array'], 'ways.*.method' => ['required', 'in:Cash,Bank,Mobile_Money'],
            'ways.*.reference' => ['nullable', 'required_if:ways.*.method,Bank,Mobile_Money', 'string', 'max:100'],
        ], ['ways.*.reference.required_if' => 'Write the reference of every payment by bank or phone.']);

        return $this->attempt(fn () => $this->estates->pay($client, $account, $data['estate_letter_no'], $data['ways'], $request->user()->id), 'The heirs were paid and the account is closed.');
    }

    private function attempt(callable $work, string $done): RedirectResponse
    {
        try {
            $work();
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }

        return back()->with('success', $done);
    }
}
