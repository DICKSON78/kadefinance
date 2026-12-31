<?php

namespace App\Http\Controllers;

use App\Models\Charge;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Services\InterestTaxes;
use App\Services\PdfPaper;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The papers of a savings account that a client takes home or signs. */
class SavingsPaperController extends Controller
{
    /** For money the client paid in or took out. */
    public function receipt(SavingsTransaction $transaction): Response
    {
        abort_unless(in_array($transaction->type, ['Deposit', 'Withdrawal'], true), 404);
        $transaction->load(['account.client', 'account.product', 'account.institution', 'account.people', 'createdBy', 'charges.charge']);

        return PdfPaper::show('savings.papers.receipt', ['transaction' => $transaction, 'account' => $transaction->account], 'receipt-'.$transaction->reference.'.pdf');
    }

    /** What the client agrees to and signs when the account opens, with every rate and fee the law asks us to show. */
    public function opening(SavingsAccount $account): Response
    {
        $account->load(['client', 'product.rates', 'institution', 'people', 'group', 'branch']);

        return PdfPaper::show('savings.papers.opening', [
            'account' => $account, 'heirs' => $account->client?->heirs()->get() ?? collect(), 'taxRate' => InterestTaxes::rate((int) $account->institution_id),
            'charges' => Charge::where('is_active', true)->whereIn('module', ['savings', 'both'])->whereIn('collection_type', [Charge::ACTIVATION, Charge::WITHDRAWAL, Charge::ON_REQUEST, ...Charge::REPEATS])
                ->where(fn ($query) => $query->whereNull('savings_product_id')->orWhere('savings_product_id', $account->product_id))->orderBy('name')->get(),
        ], 'account-'.$account->account_no.'.pdf');
    }

    /** A small book with every movement of a period. */
    public function passbook(Request $request, SavingsAccount $account): Response
    {
        $period = ReportPeriod::fromRequest($request, 'year');
        $rows = $account->transactions()->whereDate('created_at', '>=', $period->start)->whereDate('created_at', '<=', $period->end)->orderBy('id')->get();

        $before = $account->transactions()->where('created_at', '<', $period->start)->latest('id')->first();

        return PdfPaper::show('savings.papers.passbook', ['account' => $account->load(['client', 'product', 'institution', 'people', 'branch']), 'period' => $period, 'rows' => $rows, 'opening' => (float) ($before?->balance_after ?? $rows->first()?->balance_before ?? 0)], 'passbook-'.$account->account_no.'.pdf', size: 'A5');
    }
}
