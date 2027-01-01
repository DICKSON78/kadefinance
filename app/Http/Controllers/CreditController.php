<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\CreditScore;
use App\Models\Loan;
use App\Services\CreditBureau;
use App\Services\CreditScoringService;
use App\Services\ListCards;
use App\Services\PdfPaper;
use App\Support\Csv;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CreditController extends Controller
{
    public function __construct(private readonly CreditScoringService $scoring) {}

    /** Every client with their last score, or the whole credit file of one. */
    public function index(Request $request): View
    {
        if ($client = Client::find($request->integer('client_id'))) {
            return view('credit.client', $this->file($client));
        }
        $latest = fn () => CreditScore::whereIn('id', CreditScore::selectRaw('max(id)')->groupBy('client_id'));
        $counts = $latest()->toBase()->selectRaw('rating, count(*) as total')->groupBy('rating')->pluck('total', 'rating');
        $show = in_array($request->query('rating'), [...array_column(CreditScoringService::BANDS, 'rating'), 'none'], true) ? $request->query('rating') : null;

        return view('credit.index', [
            'clients' => Client::with(['latestScore.generatedBy', 'bureauReports'])->where('is_active', true)
                ->when($show === 'none', fn ($query) => $query->whereNotIn('id', CreditScore::select('client_id')))->when($show && $show !== 'none', fn ($query) => $query->whereIn('id', $latest()->where('rating', $show)->select('client_id')))
                ->orderBy('first_name')->orderBy('last_name')->listing(),
            'counts' => $counts, 'show' => $show, 'average' => (float) $latest()->avg('score'), 'without' => Client::where('is_active', true)->whereNotIn('id', CreditScore::select('client_id'))->count(),
        ]);
    }

    /** What the client has with us and elsewhere, on paper. They may see what is written about them. */
    public function paper(Client $client): Response
    {
        return PdfPaper::show('credit.client_pdf', $this->file($client) + ['institution' => Tenant::institution()], 'Credit_'.$client->client_no.'.pdf');
    }

    public function assess(Request $request): JsonResponse
    {
        $request->validate(['client_id' => ['required', 'integer', Tenant::exists('clients')]]);

        return response()->json(['ok' => true] + $this->scoring->assess(Client::findOrFail($request->integer('client_id'))));
    }

    public function saveAssessment(Request $request): RedirectResponse
    {
        $request->validate(['client_id' => ['required', 'integer', Tenant::exists('clients')]]);
        $client = Client::findOrFail($request->integer('client_id'));
        $score = $this->scoring->assessAndStore($client);

        return back()->with('success', $client->full_name.' has '.$score->score.' of 100. It is kept in their file.');
    }

    public function monitor(Request $request): View|StreamedResponse
    {
        $watchlist = $this->scoring->watchlist();

        if ($request->query('export') === 'csv') {
            return Csv::download('credit-watchlist-'.now()->format('Y-m-d').'.csv', $this->scoring->csvRows($watchlist));
        }

        return view('credit.monitor', [
            'watchlist' => $watchlist,
            'cards' => app(ListCards::class)->watchlist(collect($watchlist)),
        ]);
    }

    /** @return array<string, mixed> */
    private function file(Client $client): array
    {
        $client->load(['bureauReports', 'branch']);
        $loans = $client->loans()->with(['product', 'schedules'])->whereNotIn('status', ['Draft'])->latest('id')->get();
        $running = $loans->whereIn('status', ['Disbursed', 'Active']);
        $left = $client->monthly_income === null ? null : (float) $client->monthly_income - (float) $client->monthly_expenses - (float) $running->sum(fn (Loan $loan): float => $loan->monthlyInstallment());

        return [
            'client' => $client, 'result' => $this->scoring->assess($client), 'loans' => $loans, 'running' => $running, 'left' => $left,
            'owed' => (float) $running->sum(fn (Loan $loan): float => (float) $loan->schedules->sum(fn ($row) => $row->unpaid())),
            'history' => CreditScore::with('generatedBy')->where('client_id', $client->id)->latest('id')->limit(12)->get(), 'bureauConnected' => CreditBureau::isConnected((int) $client->institution_id),
        ];
    }
}
