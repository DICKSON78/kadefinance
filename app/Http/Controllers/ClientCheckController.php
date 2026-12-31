<?php

namespace App\Http\Controllers;

use App\Models\BureauReport;
use App\Models\Client;
use App\Models\ClientCheck;
use App\Models\Document;
use App\Models\IdentityLookup;
use App\Services\ClientChecks;
use App\Services\CreditBureau;
use App\Services\IdentityRegister;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Who a client is, and what credit bureaus say about them. */
class ClientCheckController extends Controller
{
    /** Clients to look at: never checked, not proved, or due again. */
    public function index(Request $request): View
    {
        $latest = fn ($query) => $query->whereColumn('client_checks.client_id', 'clients.id')->where('passed', true)->where('id', fn ($newest) => $newest->from('client_checks as newest')->selectRaw('max(newest.id)')->whereColumn('newest.client_id', 'clients.id'));
        $risk = $request->query('risk');

        return view('clients.checks', [
            'clients' => Client::where('is_active', true)->with('checks')
                ->when($risk, fn ($query) => $query->whereHas('checks', fn ($checks) => $checks->where('risk', $risk)), fn ($query) => $query->whereDoesntHave('checks', fn ($checks) => $latest($checks)->whereDate('next_on', '>=', today())))
                ->orderBy('first_name')->listing(),
            'all' => Client::where('is_active', true)->count(), 'good' => Client::where('is_active', true)->whereHas('checks', fn ($checks) => $latest($checks)->whereDate('next_on', '>=', today()))->count(),
            'high' => Client::where('is_active', true)->whereHas('checks', fn ($checks) => $checks->where('risk', 'High'))->count(),
        ]);
    }

    public function store(Request $request, Client $client, ClientChecks $checks): RedirectResponse
    {
        $data = $request->validate(['risk' => ['required', Rule::in(array_keys(ClientCheck::RISKS))], 'passed' => ['required', 'boolean'], 'note' => ['nullable', 'required_if:passed,0', 'string', 'max:255']], ['note.required_if' => 'Write what is wrong.']);
        foreach (array_keys(ClientCheck::SEEN) as $field) {
            $data[$field] = $request->boolean($field);
        }

        return $this->attempt(fn () => $checks->record($client, ['passed' => (bool) $data['passed']] + $data, $request->user()->id), 'The check is saved.');
    }

    /** Whose ID number it is, according to the register. */
    public function look(Request $request, Client $client, IdentityRegister $register): RedirectResponse
    {
        try {
            $lookup = $register->look($client, $request->boolean('agreed'), $request->user()->id);
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()]);
        }

        return $lookup->isGood() ? back()->with('success', $lookup->outcome === IdentityLookup::SAME ? 'The register agrees: this is '.$client->full_name.'.' : 'The names agree, but not everything does. Look at the details.')
            : back()->withErrors(['general' => $lookup->outcome === IdentityLookup::NOT_FOUND ? 'The register does not know this number.' : 'The register says this number belongs to another person.']);
    }

    /** A report somebody got from the bureau by hand. */
    public function report(Request $request, Client $client, CreditBureau $bureau): RedirectResponse
    {
        $data = $request->validate([
            'bureau' => ['required', 'string', 'max:255'], 'reference' => ['nullable', 'string', 'max:100'], 'reported_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:255'], 'file' => ['nullable', ...Document::fileRules()],
            'score' => ['nullable', 'integer', 'between:0,10000'], 'open_loans' => ['nullable', 'integer', 'between:0,1000'], 'worst_days_late' => ['nullable', 'integer', 'between:0,20000'], 'defaults' => ['nullable', 'integer', 'between:0,1000'],
            'total_debt' => ['nullable', 'numeric', 'between:0,1000000000000'], 'late_amount' => ['nullable', 'numeric', 'between:0,1000000000000'],
        ]);
        if (array_filter(array_intersect_key($data, BureauReport::FIGURES), fn ($value) => $value !== null) === []) {
            return back()->withInput()->withErrors(['score' => 'Write at least one figure of the report.']);
        }
        unset($data['file']);

        return $this->attempt(fn () => DB::transaction(function () use ($request, $client, $bureau, $data): void {
            $report = $bureau->keep($client, $data, $request->user()->id);
            if ($request->hasFile('file')) {
                $report->update(['document_id' => Document::attach($client, $request->file('file'), 'Credit bureau report')->id]);
            }
        }), 'The report is saved.');
    }

    public function fetch(Request $request, Client $client, CreditBureau $bureau): RedirectResponse
    {
        return $this->attempt(fn () => $bureau->fetch($client, $request->user()->id), 'The report has arrived.');
    }

    private function attempt(callable $work, string $done): RedirectResponse
    {
        try {
            $work();
        } catch (\DomainException $problem) {
            return back()->withInput()->withErrors(['general' => $problem->getMessage()]);
        }

        return back()->with('success', $done);
    }
}
