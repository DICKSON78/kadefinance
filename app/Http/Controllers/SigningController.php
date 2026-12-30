<?php

namespace App\Http\Controllers;

use App\Models\BotMsp2Return;
use App\Models\Loan;
use App\Models\PayrollSalary;
use App\Models\Signing;
use App\Models\User;
use App\Services\PdfPaper;
use App\Services\Signings;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Signatures on loans, salaries, returns and work of a second person. */
class SigningController extends Controller
{
    public function __construct(private readonly Signings $signings) {}

    public function sign(Request $request, string $kind, int $id): RedirectResponse
    {
        $data = $request->validate(['seen' => ['required', 'string', 'size:64'], 'ref' => ['nullable', 'string', 'max:40'], 'note' => ['nullable', 'string', 'max:255']]);
        $subject = $this->subject($request->user(), $kind, $id);
        try {
            $isLast = $this->signings->sign($kind, $subject, $data['ref'] ?? '', $request->user(), $data['seen'], $data['note'] ?? null);
        } catch (\DomainException $problem) {
            return back()->withInput()->withErrors(['general' => $problem->getMessage()]);
        }

        return back()->with('success', $isLast ? 'Signed. '.['loan' => 'The loan is approved.', 'payroll' => 'The salaries are approved and posted.', 'bot' => 'The return is submitted.'][$kind] : 'Signed. The next person has been told.');
    }

    public function sendBack(Request $request, string $kind, int $id): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200'], 'ref' => ['nullable', 'string', 'max:40']], ['reason.required' => 'Say why, so that it can be put right.']);
        try {
            $this->signings->sendBack($kind, $this->subject($request->user(), $kind, $id), $data['ref'] ?? '', $request->user(), $data['reason']);
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()]);
        }

        return back()->with('success', 'Sent back. Signing starts again when it is put right.');
    }

    public function rules(Request $request): RedirectResponse
    {
        Tenant::require();
        $institution = Tenant::institution();
        $kinds = Signings::kindsFor($institution);
        $data = $request->validate(['on' => ['array'], 'on.*' => [Rule::in(array_keys($kinds))], 'role' => ['array'], 'role.*' => ['array'], 'role.*.*' => ['nullable', Rule::in(array_keys(Signings::roles($institution)))]]);
        $rules = [];
        foreach ($data['on'] ?? [] as $kind) {
            $rules[$kind] = array_map(fn (array $step, int $at) => $step[1] === null ? null : ($data['role'][$kind][$at] ?? $step[1]), $kinds[$kind]['steps'], array_keys($kinds[$kind]['steps']));
        }
        try {
            $this->signings->setRules($institution, $rules, $request->user());
        } catch (\DomainException $problem) {
            return redirect()->to(route('approvals.index').'#signatures')->withInput()->withErrors(['general' => $problem->getMessage()]);
        }

        return redirect()->to(route('approvals.index').'#signatures')->with('success', 'Saved.');
    }

    /** The salaries of a month, or work that a second person agreed to, as a signed paper. */
    public function paper(Request $request, Signing $signing): Response
    {
        abort_unless($signing->isComplete() && in_array($signing->kind, ['payroll', 'approval'], true) && $this->signings->stands($signing), 404);
        $signing->load('signatures', 'institution', 'signable');
        $user = $request->user();
        if ($signing->kind === 'payroll') {
            abort_unless($user->can('payroll.manage'), 403);
            $salaries = PayrollSalary::with('employee')->whereIn('id', array_column($signing->said(), 'id'))->orderBy('id')->get();

            return PdfPaper::download('payroll.month_pdf', ['signing' => $signing, 'salaries' => $salaries, 'institution' => $signing->institution], 'Salaries_'.$signing->ref.'.pdf');
        }
        abort_unless($user->can('approvals.decide') || $signing->signable->made_by === $user->id, 403);

        return PdfPaper::download('admin.approval_pdf', ['signing' => $signing, 'held' => $signing->signable, 'institution' => $signing->institution], 'Approval_'.$signing->signable_id.'.pdf');
    }

    /** Whoever holds a paper sees here whether it is true. It tells who signed, never whose loan it is or how much. */
    public function check(?string $code = null): View
    {
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($code ?? request()->query('code'))));
        $signing = strlen($code) === 16 ? Signing::withoutGlobalScopes()->with('signatures', 'institution')->where('check_code', $code)->first() : null;
        $answer = match (true) {
            $code === '' => null, $signing === null || ! $signing->isUntouched() => 'unknown', ! $signing->isComplete() => 'cancelled',
            default => Tenant::runAs($signing->institution_id, fn () => $this->signings->stands($signing)) ? 'true' : 'changed',
        };

        return view('signings.check', ['code' => $code, 'signing' => $answer === 'unknown' ? null : $signing, 'answer' => $answer, 'number' => $signing ? match ($signing->kind) {
            'loan' => $signing->said()['loan'], 'payroll' => $signing->ref, 'approval' => (string) $signing->signable_id, default => $signing->signable()->withoutGlobalScopes()->first()?->quarterLabel()
        } : null]);
    }

    /** The record, as far as this person may open its page. */
    private function subject(User $user, string $kind, int $id): Model
    {
        Tenant::require();
        abort_if($kind === 'payroll' && $user->cannot('payroll.manage') || $kind === 'bot' && $user->cannot('compliance.manage'), 403);

        return match ($kind) {
            'loan' => Loan::findOrFail($id),
            'payroll' => tap(Tenant::institution(), fn ($institution) => abort_unless($institution->id === $id, 404)),
            'bot' => BotMsp2Return::where('institution_id', Tenant::currentId())->findOrFail($id),
            default => abort(404),
        };
    }
}
