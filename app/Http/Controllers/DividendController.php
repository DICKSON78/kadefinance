<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Dividend;
use App\Models\DividendLine;
use App\Models\JournalEntryLine;
use App\Models\ShareProduct;
use App\Services\JournalPoster;
use App\Services\ListCards;
use App\Services\Shares;
use App\Support\Csv;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Profit shared out among the members. */
class DividendController extends Controller
{
    public function __construct(private readonly Shares $shares) {}

    public function index(Request $request): View
    {
        $kept = $request->user()->can('shares.setup') ? (float) JournalEntryLine::whereHas('journal', fn ($journal) => $journal->where('status', 'Posted'))->whereHas('coa', fn ($coa) => $coa->where('code', JournalPoster::RETAINED_EARNINGS))->selectRaw('COALESCE(SUM(credit - debit), 0) as kept')->value('kept') : null;

        return view('savings.shares.dividends', ['cards' => app(ListCards::class)->dividends(), 'dividends' => Dividend::with('product')->withCount('lines')->withSum(['lines as paid' => fn ($lines) => $lines->whereNotNull('paid_on')], 'amount')->latest('ends_on')->listing(), 'products' => ShareProduct::orderBy('name')->get(['id', 'name']), 'kept' => $kept, 'tax' => Dividend::latest('id')->value('tax_pct') ?? 0]);
    }

    public function show(Request $request, Dividend $dividend): View|StreamedResponse
    {
        $lines = $dividend->lines()->with(['account.client', 'account.savingsAccount'])->orderByDesc('amount');
        if ($request->query('export') === 'csv') {
            return Csv::download('dividend-'.$dividend->ends_on->toDateString().'.csv', [['Account', 'Member', 'Share days', 'Dividend', 'Tax', 'To pay', 'Paid on'], ...$lines->get()->map(fn (DividendLine $line) => [$line->account->account_no, $line->account->client?->full_name, $line->share_days, $line->amount, $line->tax, $line->net(), $line->paid_on?->toDateString()])->all()]);
        }

        return view('savings.shares.dividend', ['dividend' => $dividend, 'lines' => $lines->listing(), 'totals' => ['tax' => $dividend->lines()->sum('tax'), 'waiting' => $dividend->lines()->whereNull('paid_on')->sum('amount')]]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['share_product_id' => ['required', Tenant::exists('share_products')], 'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on', 'before_or_equal:today'], 'amount' => ['required', 'numeric', 'min:1', 'max:1000000000000'], 'tax_pct' => ['required', 'numeric', 'between:0,50']]);
        try {
            $dividend = $this->shares->plan(ShareProduct::findOrFail($data['share_product_id']), CarbonImmutable::parse($data['starts_on']), CarbonImmutable::parse($data['ends_on']), (float) $data['amount'], (float) $data['tax_pct'], $request->user()->id);
        } catch (\DomainException $problem) {
            return back()->withInput()->withErrors(['general' => $problem->getMessage()]);
        }

        return redirect()->route('savings.dividends.show', $dividend)->with('success', 'Look at the part of each member, then approve it.');
    }

    public function approve(Request $request, Dividend $dividend): RedirectResponse
    {
        try {
            $this->shares->approve($dividend, $request->user()->id);
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()]);
        }
        $left = $dividend->lines()->whereNull('paid_on')->count();

        return back()->with('success', $left ? "Approved. {$left} member(s) without a savings account are paid by hand." : 'Approved. The money is in the savings of the members.');
    }

    public function pay(Request $request, DividendLine $line): RedirectResponse
    {
        // The line carries no institution; its dividend does.
        Dividend::findOrFail($line->dividend_id);
        $data = $request->validate(['payment_method' => ['required', Rule::in(array_keys(ShareController::METHODS))]]);
        try {
            $this->shares->pay($line, $data['payment_method'], $request->user()->id);
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()]);
        }

        return back()->with('success', 'Paid TZS '.number_format($line->net()).'.');
    }

    public function destroy(Dividend $dividend): RedirectResponse
    {
        if ($dividend->status !== 'Draft') {
            return back()->withErrors(['general' => 'An approved dividend cannot be removed.']);
        }
        $dividend->delete();
        AuditLog::record('DELETE', $dividend, $dividend->product->name, 'Dividend draft removed');

        return redirect()->route('savings.dividends')->with('success', 'Removed.');
    }
}
