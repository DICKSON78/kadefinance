<?php

namespace App\Http\Controllers\Insurance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Insurance\Policy;
use App\Models\Insurance\Receipt;
use App\Services\Insurance\Premiums;
use App\Services\Insurance\Settlements;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PremiumController extends Controller
{
    public function index(Request $request, Premiums $premiums, Settlements $settlements): View
    {
        $debtors = $premiums->debtors();
        $owing = $debtors->where('owed', '>', 0)->sortByDesc('overdue')->values();
        $search = trim((string) $request->query('search'));
        $shown = $search === '' ? $owing : $owing->filter(fn (array $row) => str_contains(mb_strtolower($row['policy']->policy_no.' '.$row['policy']->customer->name.' '.$row['policy']->customer->phone), mb_strtolower($search)))->values();
        $page = max(1, $request->integer('page'));

        return view('insurer.premium', [
            'tab' => $request->query('tab') === 'receipts' ? 'receipts' : 'owed',
            'debtors' => new LengthAwarePaginator($shown->forPage($page, 20), $shown->count(), 20, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'buckets' => collect(['Not due', '1 to 30 days', '31 to 60 days', '61 to 90 days', 'Over 90 days'])->mapWithKeys(fn (string $name) => [$name => round($owing->sum("buckets.{$name}"), 2)]),
            'owed' => $owing->sum('owed'), 'overdue' => $owing->sum('overdue'), 'credits' => $debtors->where('owed', '<', 0)->values(),
            'receivedThisMonth' => (float) Receipt::whereNull('reversed_at')->where('kind', 'Receipt')->whereDate('received_on', '>=', today()->startOfMonth())->sum('amount'),
            'receipts' => Receipt::with('policy.customer', 'author')->latest('id')->paginate(20, pageName: 'receipts')->withQueryString(),
            'taxes' => $settlements->taxes((int) Tenant::currentId()),
        ]);
    }

    public function store(Request $request, Policy $policy, Premiums $premiums): RedirectResponse
    {
        abort_if($policy->isQuote(), 404);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['Receipt', 'Refund'])], 'amount' => ['required', 'numeric', 'gt:0'], 'received_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(['Cash', 'Bank', 'Mobile_Money'])], 'reference' => ['nullable', 'string', 'max:120'],
        ]);
        $receipt = $premiums->record($policy, $data['kind'], $request->only('amount', 'received_on', 'method', 'reference'));
        AuditLog::record('PAYMENT', $receipt, $receipt->receipt_no, "{$receipt->kind} of TZS ".number_format((float) $receipt->amount)." on {$policy->policy_no}");

        return redirect()->route('ins.receipts.show', $receipt)->with('success', $receipt->kind === 'Refund' ? 'Refund recorded.' : 'Premium received.');
    }

    public function show(Receipt $receipt): View
    {
        return view('insurer.receipt', ['receipt' => $receipt->load('policy.customer', 'policy.product', 'policy.transactions', 'policy.receipts', 'author')]);
    }

    public function reverse(Request $request, Receipt $receipt, Premiums $premiums): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $premiums->reverse($receipt, $data['reason']);
        AuditLog::record('REVERSE', $receipt, $receipt->receipt_no, "Reversed: {$data['reason']}");

        return back()->with('success', "{$receipt->receipt_no} is reversed.");
    }

    /** VAT, levy and stamp duty handed over to the authority. */
    public function payTax(Request $request, Settlements $settlements): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(Settlements::TAX_TYPES)], 'amount' => ['required', 'numeric', 'gt:0'], 'settled_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(['Cash', 'Bank', 'Mobile_Money'])], 'reference' => ['nullable', 'string', 'max:120'],
        ]);
        $settlement = $settlements->record($data);
        AuditLog::record('PAY', $settlement, $settlement->settlement_no, "{$settlement->type}: TZS ".number_format((float) $settlement->amount));

        return back()->with('success', 'Payment recorded.');
    }
}
