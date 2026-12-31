<?php

namespace App\Http\Controllers;

use App\Models\MoneySending;
use App\Services\MoneySendings;
use App\Support\Csv;
use App\Support\MoneyPlaces;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Which banks and networks the loans went to, how many people received them, and whether it was confirmed. */
class MoneySendingController extends Controller
{
    public function index(Request $request): View|StreamedResponse
    {
        Tenant::require();
        $period = ReportPeriod::fromRequest($request, 'year');
        $data = $request->validate(['method' => ['nullable', Rule::in(array_keys(MoneyPlaces::METHODS))], 'provider' => ['nullable', 'string', 'max:30'], 'status' => ['nullable', Rule::in(array_keys(MoneySending::STATUSES))]]);
        $sent = MoneySending::query()->whereDate('sent_on', '>=', $period->start)->whereDate('sent_on', '<=', $period->end);

        // What was undone never went anywhere, so it stays out of the sums.
        $places = (clone $sent)->where('status', '!=', MoneySending::TAKEN_BACK)->groupBy('method', 'provider')
            ->selectRaw('method, provider, COUNT(DISTINCT client_id) as people, COUNT(DISTINCT loan_id) as loans, SUM(amount) as total, SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as received, SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as missing', [MoneySending::RECEIVED, MoneySending::NOT_RECEIVED])
            ->orderByDesc('total')->toBase()->get();
        $list = (clone $sent)->with(['gateway', 'loan', 'client', 'coa', 'sender', 'settler'])
            ->when($data['method'] ?? null, fn (Builder $query, string $method) => $query->where('method', $method))
            ->when($data['provider'] ?? null, fn (Builder $query, string $provider) => $provider === 'none' ? $query->whereNull('provider') : $query->where('provider', $provider))
            ->when($data['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))->latest('sent_on')->latest('id');

        if ($request->query('export') === 'csv') {
            return Csv::download('where-loans-went-'.$period->end->toDateString().'.csv', (function () use ($list) {
                yield ['Date', 'Loan', 'Client', 'Way', 'Bank or network', 'Account', 'Name on the account', 'Reference', 'Amount', 'From our account', 'Status', 'Sent by', 'Confirmed by', 'Confirmed on', 'Note'];
                foreach ($list->lazy(500) as $row) {
                    yield [$row->sent_on->toDateString(), $row->loan?->loan_no, $row->client?->full_name, MoneyPlaces::METHODS[$row->method] ?? $row->method, $row->place(), $row->account_no, $row->account_name, $row->reference, $row->amount, $row->coa?->name, MoneySending::STATUSES[$row->status][0], $row->sender?->name, $row->settler?->name, $row->settled_at?->toDateString(), implode('. ', array_filter([$row->note, $row->settled_note]))];
                }
            })());
        }

        return view('loans.money_sent', [
            'period' => $period, 'places' => $places, 'sendings' => $list->listing(),
            'people' => (clone $sent)->where('status', '!=', MoneySending::TAKEN_BACK)->distinct()->count('client_id'),
        ]);
    }

    public function settle(Request $request, MoneySending $sending, MoneySendings $sendings): RedirectResponse
    {
        $data = $request->validate(['arrived' => ['required', 'boolean'], 'note' => ['nullable', 'required_if:arrived,0', 'string', 'max:255']], ['note.required_if' => 'Write what the borrower or the bank said.']);
        $sendings->settle($sending, (bool) $data['arrived'], $data['note'] ?? null, $request->user());

        return back()->with($data['arrived'] ? 'success' : 'info', $data['arrived'] ? 'Written down: the borrower has the money.' : 'Written down: the money did not arrive. When the bank gives it back, take the payout back on the loan.');
    }
}
