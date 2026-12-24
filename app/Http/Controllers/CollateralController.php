<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Collateral;
use App\Models\Loan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The register of collateral held for loans (GN 679 of 2019, reg. 41(2)). */
class CollateralController extends Controller
{
    public function index(Request $request): View
    {
        $collaterals = Collateral::with(['loan.client', 'type'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w
                ->where('description', 'like', "%{$request->search}%")
                ->orWhereHas('loan', fn ($l) => $l->where('loan_no', 'like', "%{$request->search}%"))))
            ->orderByDesc('id')->paginate(20)->withQueryString();

        return view('loans.collaterals', [
            'collaterals' => $collaterals,
            'heldValue' => Collateral::where('status', 'Active')->sum('value'),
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
        ]);

        $collateral = $loan->collaterals()->create($data + [
            'status' => 'Active',
            'institution_id' => $loan->institution_id,
            'branch_id' => $loan->branch_id,
            'created_by' => Auth::id(),
        ]);
        $this->audit($loan, 'COLLATERAL_ADD', 'Collateral registered: '.$collateral->description);

        return back()->with('success', 'Collateral registered.');
    }

    public function release(Collateral $collateral): RedirectResponse
    {
        abort_unless($collateral->status === 'Active', 403, 'This collateral has already been released.');

        $loan = $collateral->loan;
        if (in_array($loan->status, ['Approved', 'Disbursed', 'Active', 'Written_Off'])) {
            return back()->withErrors(['general' => 'Collateral stays held until the loan is fully paid.']);
        }

        $collateral->update(['status' => 'Released', 'released_at' => now()]);
        $this->audit($loan, 'COLLATERAL_RELEASE', 'Collateral released: '.$collateral->description);

        return back()->with('success', 'Collateral released.');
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
