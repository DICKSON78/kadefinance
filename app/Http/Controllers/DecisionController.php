<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BureauReport;
use App\Models\ClientCheck;
use App\Models\DecisionRule;
use App\Models\LoanProduct;
use App\Services\CreditBureau;
use App\Services\CreditScoringService;
use App\Services\DecisionRules;
use App\Services\IdentityRegister;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What the institution looks at before it lends: its rules, its score, who must be checked, and the credit bureau. */
class DecisionController extends Controller
{
    public function index(): View
    {
        Tenant::require();

        return view('loans.decisions', [
            'rules' => DecisionRule::with('product')->orderByDesc('is_active')->orderBy('id')->get(), 'products' => LoanProduct::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'register' => ['token' => null, 'has_token' => filled(IdentityRegister::settings(Tenant::currentId())['token'])] + IdentityRegister::settings(Tenant::currentId()),
            'settings' => DecisionRules::settings(Tenant::currentId()), 'bureau' => ['token' => null, 'has_token' => filled(CreditBureau::settings(Tenant::currentId())['token'])] + CreditBureau::settings(Tenant::currentId()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $rule = DecisionRule::create($this->validated($request) + ['institution_id' => Tenant::idForCreate(), 'is_active' => true]);
        AuditLog::record('CREATE', $rule, 'RULE', 'New lending rule: '.$rule->name);

        return back()->with('success', 'The rule counts from now on.');
    }

    public function update(Request $request, DecisionRule $rule): RedirectResponse
    {
        $rule->update($this->validated($request) + ['is_active' => $request->boolean('is_active')]);
        AuditLog::record('UPDATE', $rule, 'RULE', 'Changed the lending rule: '.$rule->name);

        return back()->with('success', 'Saved.');
    }

    public function destroy(DecisionRule $rule): RedirectResponse
    {
        AuditLog::record('DELETE', $rule, 'RULE', 'Removed the lending rule: '.$rule->name);
        $rule->delete();

        return back()->with('success', 'Removed.');
    }

    public function settings(Request $request, DecisionRules $rules): RedirectResponse
    {
        Tenant::require();
        $data = $request->validate([
            'check_days' => ['required', 'array:'.implode(',', array_keys(ClientCheck::RISKS))], 'check_days.*' => ['required', 'integer', 'between:1,3650'],
            'weights' => ['required', 'array:'.implode(',', array_keys(CreditScoringService::WEIGHTS))], 'weights.*' => ['required', 'integer', 'between:0,100'],
        ]);
        if (array_sum($data['weights']) < 1) {
            return back()->withInput()->withErrors(['weights' => 'At least one part must give points.']);
        }
        $rules->save(Tenant::institution(), ['needs_check' => $request->boolean('needs_check'), 'check_days' => array_map('intval', $data['check_days']), 'weights' => array_map('intval', $data['weights'])]);
        AuditLog::record('UPDATE', Tenant::institution(), 'RULE', 'Changed the score and the checks of clients');

        return back()->with('success', 'Saved.');
    }

    public function bureau(Request $request, CreditBureau $bureau): RedirectResponse
    {
        Tenant::require();
        $field = ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_.\-]+$/'];
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'], 'url' => ['nullable', 'url', 'max:500'], 'header' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9-]+$/'], 'token' => ['nullable', 'string', 'max:2000'],
            'ask' => ['nullable', 'array:'.implode(',', array_keys(CreditBureau::ASKED))], 'ask.*' => $field, 'answer' => ['nullable', 'array:reference,'.implode(',', array_keys(BureauReport::FIGURES))], 'answer.*' => $field,
        ]);
        try {
            $bureau->connect(Tenant::institution(), ['ask' => array_filter($data['ask'] ?? []), 'answer' => array_filter($data['answer'] ?? [])] + $data);
        } catch (\DomainException $problem) {
            return back()->withInput($request->except('token'))->withErrors(['url' => $problem->getMessage()]);
        }

        return back()->with('success', 'Saved.');
    }

    /** Where identity numbers are looked up. */
    public function register(Request $request, IdentityRegister $register): RedirectResponse
    {
        Tenant::require();
        $field = ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_.\-]+$/'];
        $data = $request->validate([
            'way' => ['required', Rule::in(array_keys(IdentityRegister::WAYS))], 'url' => ['nullable', 'required_if:way,own', 'url', 'max:500'], 'header' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9-]+$/'], 'token' => ['nullable', 'string', 'max:2000'], 'needed' => ['nullable', 'boolean'],
            'ask' => ['nullable', 'array:'.implode(',', array_keys(IdentityRegister::ASKED))], 'ask.*' => $field, 'answer' => ['nullable', 'array:'.implode(',', array_keys(IdentityRegister::ANSWER))], 'answer.*' => $field,
        ]);
        try {
            $register->connect(Tenant::institution(), ['needed' => $request->boolean('needed'), 'ask' => array_filter($data['ask'] ?? []), 'answer' => array_filter($data['answer'] ?? [])] + $data);
        } catch (\DomainException $problem) {
            return back()->withInput($request->except('token'))->withErrors(['general' => $problem->getMessage()]);
        }

        return back()->with('success', 'Saved.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'product_id' => ['nullable', Tenant::exists('loan_products')], 'field' => ['required', Rule::in(array_keys(DecisionRules::FIELDS))], 'test' => ['required', Rule::in(array_keys(DecisionRule::TESTS))],
            'value' => ['nullable', 'required_unless:test,unknown', 'numeric', 'between:-1000000000000,1000000000000'], 'outcome' => ['required', Rule::in(array_keys(DecisionRule::OUTCOMES)), ...($request->input('field') === 'score' ? ['not_in:points'] : [])],
            'points' => ['nullable', 'required_if:outcome,points', 'integer', 'between:-100,100'],
        ], ['outcome.not_in' => 'The score cannot change itself.', 'value.required_unless' => 'Write the number to compare with.', 'points.required_if' => 'Write how many points.']);

        return ['value' => $data['test'] === 'unknown' ? null : $data['value'], 'points' => $data['outcome'] === 'points' ? (int) $data['points'] : 0, 'product_id' => $data['product_id'] ?? null] + $data;
    }
}
