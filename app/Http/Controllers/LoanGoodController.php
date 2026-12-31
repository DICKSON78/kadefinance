<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Loan;
use App\Models\LoanGood;
use App\Services\GoodsLoans;
use App\Services\PdfPaper;
use App\Services\Stamp;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** The goods of a loan: that they arrived, the paper that says so, and holding them until the loan is repaid. */
class LoanGoodController extends Controller
{
    public function __construct(private readonly GoodsLoans $goods) {}

    public function deliver(Request $request, Loan $loan): RedirectResponse
    {
        $data = $request->validate([
            'goods' => ['required', 'array'], 'goods.*' => ['integer'],
            'delivered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', ...($loan->disbursement_date ? ['after_or_equal:'.$loan->application_date->toDateString()] : [])],
            'received_by' => ['required', 'string', 'max:255'], 'delivery_note' => ['nullable', 'string', 'max:255'],
            'photos' => ['nullable', 'array', 'max:5'], 'photos.*' => Document::fileRules(),
        ], ['goods.required' => 'Tick the goods that arrived.'], ['delivered_on' => 'date', 'received_by' => 'name of who received them']);

        return $this->attempt(fn () => $this->goods->deliver($loan, $data, $request->user(), $request->file('photos') ?? []), 'The goods are confirmed.');
    }

    public function back(Request $request, LoanGood $good): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];

        return $this->attempt(fn () => $this->goods->returned($good, $reason, $request->user()), 'Written down. The goods count as not delivered.');
    }

    public function hold(Request $request, LoanGood $good): RedirectResponse
    {
        $type = $request->validate(['collateral_type_id' => ['required', Rule::exists('collateral_types', 'id')->where('is_active', true)]])['collateral_type_id'];

        return $this->attempt(fn () => $this->goods->hold($good, (int) $type, $request->user()), 'The item is held as collateral until the loan is repaid.');
    }

    /** Signed by the borrower and the seller when the goods change hands. */
    public function note(Loan $loan): Response
    {
        abort_unless($loan->givesGoods(), 404);
        $loan->load(['client', 'vendor', 'goods', 'institution']);

        return PdfPaper::show('loans.goods_pdf', ['loan' => $loan, 'institution' => $loan->institution ?? Tenant::institution(), 'worth' => $this->goods->worth($loan->goods), 'byBorrower' => $this->goods->byBorrower($loan), 'stamp' => $loan->isGranted() ? Stamp::onPaper($loan->institution) : null], "Delivery_note_{$loan->loan_no}.pdf");
    }

    private function attempt(callable $work, string $done): RedirectResponse
    {
        try {
            $work();
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()]);
        }

        return back()->with('success', $done);
    }
}
