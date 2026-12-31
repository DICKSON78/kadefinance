<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Collateral;
use App\Models\CollateralSale;
use App\Models\CollateralShortfall;
use App\Models\Document;
use App\Models\Loan;
use App\Models\Security;
use App\Services\CollateralCover;
use App\Services\Securities;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The register of collateral held for loans (GN 679 of 2019, reg. 41(2)). */
class CollateralController extends Controller
{
    public function __construct(private readonly CollateralCover $cover) {}

    /** Write down what the item is worth now. */
    public function revalue(Request $request, Collateral $collateral): RedirectResponse
    {
        abort_if($collateral->security_id !== null, 403, 'This item follows the price of the security.');
        $data = $request->validate(['value' => ['required', 'numeric', 'min:0'], 'valued_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'valued_by' => ['nullable', 'string', 'max:255'], 'note' => ['nullable', 'string', 'max:255']]);

        return $this->attempt(fn () => $this->cover->revalue($collateral, $data, $request->user()->id), 'The new value is saved.');
    }

    /** Let an item the borrower already gave for one loan secure another. */
    public function share(Request $request, Loan $loan): RedirectResponse
    {
        abort_unless(in_array($loan->status, ['Pending', 'Approved', 'Disbursed', 'Active'], true), 403, 'This loan is closed.');
        $id = $request->validate(['collateral_id' => ['required', Tenant::exists('collaterals')->where('status', 'Active')]])['collateral_id'];
        $item = Collateral::with('loan')->findOrFail($id);
        if ($item->loan?->client_id !== $loan->client_id || $item->loan_id === $loan->id) {
            return back()->withErrors(['general' => 'Choose an item the same borrower gave for another loan.']);
        }
        $item->otherLoans()->syncWithoutDetaching([$loan->id]);
        $this->audit($loan, 'COLLATERAL_ADD', 'Also secured by: '.$item->description);

        return back()->with('success', $item->description.' secures this loan too.');
    }

    public function sell(Request $request, Loan $loan, Collateral $collateral): RedirectResponse
    {
        $data = $request->validate([
            'sold_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', ...($loan->disbursement_date ? ['after_or_equal:'.$loan->disbursement_date->toDateString()] : [])],
            'price' => ['required', 'numeric', 'min:1'], 'costs' => ['nullable', 'numeric', 'min:0', 'lt:price'], 'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'],
            'buyer' => ['nullable', 'string', 'max:255'], 'reason' => ['required', 'string', 'max:255'], 'quantity' => ['nullable', 'numeric', 'gt:0'],
        ]);

        return $this->attempt(fn () => $this->cover->sell($collateral, $loan, $data, $request->user()->id), 'The sale is recorded.');
    }

    public function undoSale(Request $request, CollateralSale $sale): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];

        return $this->attempt(fn () => $this->cover->undoSale($sale, $reason, $request->user()->id), 'The sale is reversed and the item is held again.');
    }

    private function attempt(callable $work, string $done): RedirectResponse
    {
        try {
            $work();
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', $done);
    }

    public function index(Request $request): View
    {
        $collaterals = Collateral::with(['loan.client', 'type', 'security', 'documents'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->searched($request->query('search'))
            ->orderByDesc('id')->listing(search: false);

        $held = Collateral::where('status', 'Active')->with('otherLoans:id')->get(['id', 'loan_id', 'value']);
        // One item can stand for more loans than the one it was brought for.
        $securedIds = $held->flatMap(fn (Collateral $item) => [$item->loan_id, ...$item->otherLoans->modelKeys()])->unique();
        $openLoans = Loan::whereIn('status', ['Approved', 'Disbursed', 'Active']);

        return view('loans.collaterals', [
            'collaterals' => $collaterals, 'held' => $held, 'counts' => Collateral::selectRaw('status, COUNT(*) as number')->groupBy('status')->pluck('number', 'status'),
            'openLoans' => (clone $openLoans)->count(), 'secured' => (clone $openLoans)->whereIn('id', $securedIds)->count(),
            'heldValue' => (float) $held->sum('value'), 'cover' => $this->cover,
            'shortfalls' => CollateralShortfall::with('loan.client')->whereNull('cured_on')->orderBy('cure_by')->get(),
        ]);
    }

    public function store(Request $request, Loan $loan): RedirectResponse
    {
        abort_unless(in_array($loan->status, ['Pending', 'Approved', 'Disbursed', 'Active']), 403, 'This loan is closed.');

        $data = $request->validate([
            'collateral_type_id' => ['required', Rule::exists('collateral_types', 'id')->where('is_active', true)],
            'description' => ['required', 'string', 'max:500'],
            'value' => ['required', 'numeric', 'min:1'],
            'valuation_date' => ['nullable', 'date', 'before_or_equal:today'],
            'document_ref' => ['nullable', 'string', 'max:255'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => Document::fileRules(),
            'paper' => ['nullable', ...Document::fileRules()],
        ]);
        $photos = Arr::pull($data, 'photos') ?? [];
        $paper = Arr::pull($data, 'paper');

        $collateral = $loan->collaterals()->create($data + [
            'status' => 'Active',
            'institution_id' => $loan->institution_id,
            'branch_id' => $loan->branch_id,
            'created_by' => Auth::id(),
        ]);
        foreach ($photos as $photo) {
            Document::attach($collateral, $photo, 'Photo of the item');
        }
        if ($paper) {
            Document::attach($collateral, $paper, 'Collateral document');
        }
        $this->audit($loan, 'COLLATERAL_ADD', 'Collateral registered: '.$collateral->description);
        $this->cover->look($loan);

        return back()->with('success', 'Collateral registered.');
    }

    /** Give an item back: when its loans are paid, or earlier when what stays is enough. */
    public function release(Request $request, Collateral $collateral): RedirectResponse
    {
        $data = $request->validate(['quantity' => ['nullable', 'numeric', 'gt:0']]);

        return $this->attempt(fn () => $this->cover->release($collateral, isset($data['quantity']) ? (float) $data['quantity'] : null), 'Collateral released.');
    }

    public function pledge(Request $request, Loan $loan, Securities $securities): RedirectResponse
    {
        abort_unless(in_array($loan->status, ['Pending', 'Approved', 'Disbursed', 'Active'], true), 403, 'This loan is closed.');
        $data = $request->validate(['security_id' => ['required', Tenant::exists('securities')->where('is_active', true)], 'quantity' => ['required', 'numeric', 'gt:0', 'max:1000000000'], 'document_ref' => ['nullable', 'string', 'max:255']]);

        return $this->attempt(fn () => $securities->pledge($loan, Security::findOrFail($data['security_id']), (float) $data['quantity'], $data['document_ref'] ?? null, $request->user()->id), 'Collateral registered.');
    }

    private function audit(Loan $loan, string $action, string $summary): void
    {
        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => Auth::user()->username,
            'action' => $action,
            'entity_type' => 'Loan',
            'entity_id' => $loan->id,
            'entity_code' => $loan->loan_no,
            'summary' => $summary,
            'institution_id' => $loan->institution_id,
        ]);
    }
}
