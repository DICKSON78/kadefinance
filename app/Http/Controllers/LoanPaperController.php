<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Guarantor;
use App\Models\Loan;
use App\Services\ListCards;
use App\Services\LoanPapers;
use App\Services\PdfPaper;
use App\Services\Stamp;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Papers that go out to be signed, and which of them came back. */
class LoanPaperController extends Controller
{
    public function agreements(Request $request): View
    {
        $show = $request->query('show') === 'back' ? 'back' : 'out';
        $signed = fn ($query) => $query->where('type', Document::AGREEMENT)->where('verdict', '!=', Document::REFUSED);
        $loans = Loan::whereIn('status', ['Approved', 'Disbursed', 'Active'])->with(['client', 'loanOfficer', 'documents' => $signed]);

        return view('loans.agreements', [
            'show' => $show, 'cards' => app(ListCards::class)->agreements(),
            'loans' => ($show === 'back' ? $loans->whereHas('documents', $signed) : $loans->whereDoesntHave('documents', $signed))->orderBy('approval_date')->orderBy('id')->listing(),
        ]);
    }

    /** What a guarantor answers for, in writing, with a place for their signature (GN 679 of 2019, reg. 55). */
    public function statement(Request $request, Loan $loan, Guarantor $guarantor): Response
    {
        abort_unless(in_array($guarantor->id, [$loan->guarantor1_id, $loan->guarantor2_id], true), 404);
        $data = ['loan' => $loan->load('client', 'product', 'coBorrowers'), 'guarantor' => $guarantor, 'institution' => $loan->institution ?? Tenant::institution()];
        $data += ['face' => LoanPapers::face($guarantor), 'stamp' => $loan->isGranted() ? Stamp::onPaper($data['institution']) : null];

        return $request->boolean('download')
            ? PdfPaper::download('loans.guarantor_pdf', $data, 'Guarantor_'.$loan->loan_no.'.pdf')
            : PdfPaper::show('loans.guarantor_pdf', $data, 'Guarantor_'.$loan->loan_no.'.pdf');
    }
}
