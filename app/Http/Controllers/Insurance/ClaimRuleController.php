<?php

namespace App\Http\Controllers\Insurance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\InstitutionSetting;
use App\Models\Insurance\Claim;
use App\Models\Insurance\ClaimRule;
use App\Models\Insurance\Product;
use App\Services\Insurance\Claims;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The questions asked about every claim. */
class ClaimRuleController extends Controller
{
    public function index(): View
    {
        return view('insurer.claims.rules', ['rules' => ClaimRule::with('product')->orderByDesc('is_active')->orderBy('id')->get(), 'products' => Product::orderBy('name')->pluck('name', 'id'), 'fastLimit' => Claims::fastLimit(Tenant::require())]);
    }

    /** Up to how much a loss is settled without sending an assessor. */
    public function fastLimit(Request $request): RedirectResponse
    {
        $limit = round((float) $request->validate(['limit' => ['required', 'numeric', 'min:0', 'max:999999999999']])['limit'], 2);
        InstitutionSetting::setValue(Tenant::require(), Claim::FAST_LIMIT, (string) $limit);
        AuditLog::record('UPDATE', Tenant::institution(), Tenant::institution()->code, 'Claims without an assessor: '.($limit > 0 ? 'up to TZS '.number_format($limit) : 'off'));

        return back()->with('success', $limit > 0 ? 'Losses up to TZS '.number_format($limit).' can be settled without an assessor.' : 'Every claim needs an assessor again.');
    }

    public function store(Request $request): RedirectResponse
    {
        if ($request->boolean('usual')) {
            foreach (ClaimRule::CHECKS as $check => $about) {
                ClaimRule::firstOrCreate(['check' => $check, 'product_id' => null], ['value' => $about['usual'], 'action' => ClaimRule::FLAG, 'created_by' => $request->user()->id]);
            }

            return back()->with('success', 'The usual checks are on. Change the numbers to suit the company.');
        }
        $rule = ClaimRule::create($this->validated($request) + ['created_by' => $request->user()->id]);
        AuditLog::record('CREATE', $rule, null, 'Claim check: '.ClaimRule::CHECKS[$rule->check]['label']);

        return back()->with('success', 'Check added.');
    }

    public function update(Request $request, ClaimRule $rule): RedirectResponse
    {
        $rule->update($this->validated($request) + ['is_active' => $request->boolean('is_active')]);
        AuditLog::record('UPDATE', $rule, null, 'Claim check: '.ClaimRule::CHECKS[$rule->check]['label'].($rule->is_active ? '' : ', off'));

        return back()->with('success', 'Check saved.');
    }

    public function destroy(ClaimRule $rule): RedirectResponse
    {
        AuditLog::record('DELETE', $rule, null, 'Claim check: '.ClaimRule::CHECKS[$rule->check]['label']);
        $rule->delete();

        return back()->with('success', 'Check removed.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'check' => ['required', Rule::in(array_keys(ClaimRule::CHECKS))], 'product_id' => ['nullable', Tenant::exists('ins_products')], 'action' => ['required', Rule::in([ClaimRule::FLAG, ClaimRule::STOP])],
            'value' => [Rule::requiredIf(fn () => (ClaimRule::CHECKS[$request->input('check')]['value'] ?? null) !== null), 'nullable', 'numeric', 'min:0', 'max:1000000000000'],
        ]);

        return ['value' => ClaimRule::CHECKS[$data['check']]['value'] === null ? null : $data['value']] + $data + ['product_id' => null];
    }
}
