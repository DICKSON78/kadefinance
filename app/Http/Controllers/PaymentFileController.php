<?php

namespace App\Http\Controllers;

use App\Models\PaymentFile;
use App\Services\PaymentFiles;
use App\Support\Csv;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentFileController extends Controller
{
    public function index(): View
    {
        return view('loans.payment_files', ['files' => PaymentFile::with('author')->latest('id')->paginate(20)]);
    }

    public function show(PaymentFile $file): View
    {
        return view('loans.payment_file', ['file' => $file, 'payments' => $file->repayments()->withoutGlobalScope('not_reversed')->with('loan.client')->orderBy('id')->paginate(50)]);
    }

    public function template(): StreamedResponse
    {
        return Csv::download('payments.csv', [array_keys(PaymentFiles::COLUMNS), ['LN-ABC-000001', '150000', today()->toDateString(), 'Bank', 'FT26001234', 'Salary deduction']]);
    }

    public function store(Request $request, PaymentFiles $files): RedirectResponse
    {
        abort_unless(Tenant::currentId() !== null, 404);
        $file = $request->validate(['file' => ['required', 'file', 'extensions:csv,txt', 'max:2048']])['file'];
        try {
            $result = $files->record($file->getRealPath(), $file->getClientOriginalName(), Tenant::currentId(), $request->user()->id);
        } catch (\DomainException $problem) {
            return back()->withErrors(['file' => $problem->getMessage()]);
        }
        if ($result['problems']) {
            return back()->with('problems', $result['problems'])->withErrors(['file' => 'Nothing was saved. Correct the lines below and send the file again.']);
        }

        return redirect()->route('loans.payment_files.show', $result['file'])->with('success', number_format($result['file']->payments).' payments of TZS '.number_format($result['file']->total).' are recorded.');
    }
}
