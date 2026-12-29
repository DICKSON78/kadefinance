<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\CreditLine;
use App\Models\LoanProduct;
use App\Services\CreditLines;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Limits that borrowers draw on when they need money. */
class CreditLineController extends Controller
{
    public function __construct(private readonly CreditLines $lines) {}

    public function index(Request $request): View
    {
        $may = $request->user()->can('loans.apply');
        $open = CreditLine::where('status', CreditLine::OPEN)->with('loans.schedules', 'loans.payouts')->get();

        return view('loans.credit_lines', [
            'lines' => CreditLine::with(['client', 'product', 'loans.schedules', 'loans.payouts'])->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
                ->when($request->query('search'), fn ($query, $text) => $query->where(fn ($either) => $either->where('line_no', 'like', "%{$text}%")->orWhereHas('client', fn ($client) => $client->where('first_name', 'like', "%{$text}%")->orWhere('last_name', 'like', "%{$text}%"))))
                ->orderByRaw("status = 'Waiting' desc, status = 'Open' desc")->latest('id')->paginate(20)->withQueryString(),
            'open' => $open, 'clients' => $may ? Client::where('is_active', true)->orderBy('first_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'client_no']) : collect(),
            // The size of such a loan follows sales, not a limit.
            'products' => $may ? LoanProduct::where('is_active', true)->where('is_from_sales', false)->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function show(CreditLine $line): View
    {
        return view('loans.credit_line', ['line' => $line->load(['client', 'product', 'author', 'decider', 'changes.author', 'loans' => fn ($loans) => $loans->latest('id'), 'loans.schedules', 'loans.payouts'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['required', Tenant::exists('clients')->where('is_active', true)], 'product_id' => ['required', Tenant::exists('loan_products')->where('is_active', true)->where('is_from_sales', false)], 'limit_amount' => ['required', 'numeric', 'min:1000', 'max:100000000000'],
            'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on', 'after:today'], 'purpose' => ['nullable', 'string', 'max:255'],
        ]);
        [$client, $product] = [Client::findOrFail($data['client_id']), LoanProduct::findOrFail($data['product_id'])];
        try {
            $line = $this->lines->ask($client, $product, ['is_revolving' => $request->boolean('is_revolving')] + $data, $request->user()->id);
        } catch (\DomainException $problem) {
            return back()->withInput()->withErrors(['general' => $problem->getMessage()]);
        }

        return redirect()->route('loans.credit_lines.show', $line)->with('success', $line->line_no.' waits for a decision.');
    }

    public function decide(Request $request, CreditLine $line): RedirectResponse
    {
        $data = $request->validate(['agreed' => ['required', 'boolean'], 'note' => ['nullable', 'required_if:agreed,0', 'string', 'max:255']], ['note.required_if' => 'Write why it is refused.']);

        return $this->attempt(fn () => $this->lines->decide($line, (bool) $data['agreed'], $data['note'] ?? null, $request->user()), $data['agreed'] ? 'The line is open.' : 'The line is refused.');
    }

    public function change(Request $request, CreditLine $line): RedirectResponse
    {
        $data = $request->validate(['limit_amount' => ['required', 'numeric', 'min:0', 'max:100000000000'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'], 'reason' => ['required', 'string', 'max:255']]);

        return $this->attempt(fn () => $this->lines->change($line, (float) $data['limit_amount'], $data['ends_on'], $data['reason'], $request->user()), 'The limit is changed.');
    }

    public function close(Request $request, CreditLine $line): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];

        return $this->attempt(fn () => $this->lines->close($line, $reason), 'The line is closed.');
    }

    public function draw(Request $request, CreditLine $line): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1000'], 'tenor' => ['required', 'integer', 'min:1', 'max:600'], 'purpose' => ['nullable', 'string', 'max:255']]);
        try {
            $loan = $this->lines->draw($line, (float) $data['amount'], (int) $data['tenor'], $data['purpose'] ?? null, $request->user());
        } catch (\DomainException $problem) {
            return back()->withInput()->withErrors(['general' => $problem->getMessage()]);
        }

        return redirect()->route('loans.show', $loan)->with('success', $loan->loan_no.' is ready to be paid out.');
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
