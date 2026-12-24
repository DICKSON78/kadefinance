<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\CreditScore;
use App\Services\CreditScoringService;
use App\Support\Tenant;
use Illuminate\Http\Request;

class CreditController extends Controller
{
    public function __construct(private CreditScoringService $scoring) {}

    public function index(Request $request)
    {
        $clients = Client::query()
            ->withCount(['loans', 'activeLoans'])
            ->orderBy('last_name')->orderBy('first_name')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->full_name,
                'client_no' => $c->client_no,
            ]);

        $selected = null;
        $result = null;
        $history = collect();

        if ($request->has('client_id') && $request->filled('client_id')) {
            $selected = Client::find($request->integer('client_id'));
            if ($selected) {
                if ($request->boolean('persist') || $request->boolean('save')) {
                    $this->scoring->assessAndStore($selected, null, 'scorecard');
                }
                $result = $this->scoring->assess($selected);
                $history = CreditScore::query()
                    ->with('generatedBy')
                    ->where('client_id', $selected->id)
                    ->latest('id')
                    ->limit(10)
                    ->get();
            }
        }

        $watchlist = $this->scoring->watchlist();
        $atRisk = collect($watchlist)->count();

        return view('credit.index', [
            'clients' => $clients,
            'selected' => $selected,
            'result' => $result,
            'history' => $history,
            'watchlist' => $watchlist,
            'atRisk' => $atRisk,
        ]);
    }

    public function assess(Request $request)
    {
        $request->validate([
            'client_id' => ['required', 'integer', Tenant::exists('clients')],
        ]);

        $client = Client::find($request->integer('client_id'));
        $result = $this->scoring->assess($client);

        return response()->json(array_merge(['ok' => true], $result));
    }

    public function saveAssessment(Request $request)
    {
        $request->validate([
            'client_id' => ['required', 'integer', Tenant::exists('clients')],
        ]);
        $client = Client::find($request->integer('client_id'));
        $this->scoring->assessAndStore($client, null, $request->input('source', 'scorecard'));

        return back()->with('success', 'AI credit assessment saved for '.$client->full_name.'.');
    }

    public function monitor(Request $request)
    {
        $watchlist = $this->scoring->watchlist();

        if ($request->query('export') === 'csv') {
            $csv = $this->scoring->makeCsv($watchlist);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="credit-watchlist-'.now()->format('Y-m-d').'.csv"',
            ])->header('Content-Length', strlen($csv));
        }

        return view('credit.monitor', [
            'watchlist' => $watchlist,
        ]);
    }
}
