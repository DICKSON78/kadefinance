<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Models\LoanPause;
use App\Models\SkipRequest;
use App\Services\SkipRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SkipRequestController extends Controller
{
    public function __construct(private readonly SkipRequests $requests) {}

    public function store(Request $request, Loan $loan): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];

        return $this->attempt(fn () => $this->requests->ask($loan, $reason, false, $request->user()->id), 'The request waits for an answer.');
    }

    public function decide(Request $request, SkipRequest $skip): RedirectResponse
    {
        $data = $request->validate(['agreed' => ['required', 'boolean'], 'interest' => ['nullable', 'required_if:agreed,1', Rule::in([LoanPause::CHARGED, LoanPause::FREE])], 'answer' => ['nullable', 'required_if:agreed,0', 'string', 'max:255']], ['answer.required_if' => 'Write why it is refused.']);

        return $this->attempt(fn () => $this->requests->decide($skip, (bool) $data['agreed'], $data['interest'] ?? LoanPause::CHARGED, $data['answer'] ?? null, $request->user()->id), $data['agreed'] ? 'The installment is skipped, and the later ones moved on.' : 'The request is refused.');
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
