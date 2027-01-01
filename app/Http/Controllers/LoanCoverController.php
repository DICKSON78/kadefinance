<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Loan;
use App\Services\LoanCover;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Writes down whose insurance the borrower chose. */
class LoanCoverController extends Controller
{
    public function __invoke(Request $request, Loan $loan, LoanCover $cover): RedirectResponse
    {
        $hasPaper = $loan->documents()->where('type', LoanCover::PAPER)->exists();
        $data = $request->validate([
            'insurance_choice' => ['required', Rule::in([LoanCover::OURS, LoanCover::OWN])],
            'own_insurer' => ['nullable', 'required_if:insurance_choice,Own', 'string', 'max:120'],
            'own_policy_no' => ['nullable', 'required_if:insurance_choice,Own', 'string', 'max:80'],
            'own_policy_until' => ['nullable', 'required_if:insurance_choice,Own', 'date', 'after_or_equal:today'],
            'policy_file' => [Rule::requiredIf($request->input('insurance_choice') === LoanCover::OWN && ! $hasPaper), 'nullable', ...Document::fileRules()],
        ], ['own_insurer.required_if' => 'Write the insurance company.', 'own_policy_no.required_if' => 'Write the number of the policy.', 'own_policy_until.required_if' => 'Write until when it covers.', 'policy_file.required' => 'Add the policy itself.']);
        $cover->choose($loan, $data['insurance_choice'], $data, $request->file('policy_file'), $request->user()->id);

        return back()->with('success', $data['insurance_choice'] === LoanCover::OWN ? 'Their own policy is written down. No insurance fee is taken.' : 'Written down. The insurance fee is TZS '.number_format((float) $loan->refresh()->insurance_fee).'.');
    }
}
