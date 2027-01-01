<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\ExchangeRate;
use App\Models\Loan;
use App\Services\Currencies;
use App\Services\RateSource;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What a unit of each other currency is worth, and what we owe and hold in it. */
class CurrencyController extends Controller
{
    public function __construct(private readonly Currencies $currencies, private readonly RateSource $source) {}

    public function index(): View
    {
        $id = Tenant::require();
        $this->source->ready($id);

        return view('accounting.currencies', [
            'positions' => $this->currencies->positions($id),
            'loans' => Loan::where('currency', '!=', Currencies::HOME)->whereIn('status', ['Disbursed', 'Active'])->with(['client', 'schedules'])->latest('id')->listing(),
            'rates' => ExchangeRate::where('institution_id', $id)->with('creator')->orderByDesc('starts_on')->orderBy('currency')->paginate(15, pageName: 'rates')->withQueryString(),
            'names' => Currencies::names(), 'stamp' => RateSource::stamp($id), 'source' => RateSource::of($id), 'followed' => RateSource::followed($id),
            'gain' => (float) ExchangeRate::where('institution_id', $id)->whereYear('starts_on', today()->year)->sum('gain'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'currency' => ['required', Rule::in(array_keys(Currencies::names()))],
            'rate' => ['required', 'numeric', 'min:0.0001', 'max:10000000'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'sure' => ['nullable', 'boolean'],
        ], [], ['starts_on' => 'first day', 'rate' => 'rate']);
        $done = $this->currencies->record(Tenant::require(), $data['currency'], (float) $data['rate'], Carbon::parse($data['starts_on']), $request->user()->id, $request->boolean('sure'));

        return back()->with($done['left'] ? 'info' : 'success', '1 '.$data['currency'].' is TZS '.number_format((float) $data['rate'], 2).' from '.$done['rate']->starts_on->format('d M Y').'. '.$done['loans'].' loans and '.$done['applications'].' applications follow it.'
            .($done['left'] ? ' These loans could not follow: '.implode(', ', $done['left']).'.' : ''));
    }

    public function source(Request $request): RedirectResponse
    {
        $data = $request->validate(['source' => ['required', Rule::in(array_keys(RateSource::NAMES))], 'currencies' => ['nullable', 'array'], 'currencies.*' => [Rule::in(array_keys(Currencies::names()))]]);
        $this->source->choose(Tenant::institution(), $data['source'], array_values($data['currencies'] ?? []));

        return $this->answer($request);
    }

    public function refresh(Request $request): RedirectResponse
    {
        return $this->answer($request);
    }

    /** Asked every minute by an open page. What comes in is written on the system, not on who is looking. */
    public function live(): JsonResponse
    {
        $id = Tenant::require();

        return response()->json(['read' => $this->source->look($id), 'stamp' => RateSource::stamp($id), 'at' => now()->format('H:i')]);
    }

    private function answer(Request $request): RedirectResponse
    {
        $result = $this->source->update(Tenant::require(), $request->user()->id);

        return back()->with($result['problems'] ? 'info' : 'success', trim(($result['done'] ? 'Rates of today: '.implode(', ', $result['done']).'. ' : ($result['problems'] ? '' : 'Saved. The rates are up to date. ')).implode(' ', $result['problems'])));
    }
}
