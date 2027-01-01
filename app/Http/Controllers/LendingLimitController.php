<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\CollateralType;
use App\Models\InstitutionSetting;
use App\Services\ClientCare;
use App\Services\ClientProfile;
use App\Services\LendingLimits;
use App\Services\LoanLadder;
use App\Services\LoanPapers;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** How much one borrower may owe, and how far each kind of collateral counts. */
class LendingLimitController extends Controller
{
    public function index(): View
    {
        Tenant::require();

        return view('loans.limits', [
            'settings' => LendingLimits::settings(Tenant::currentId()), 'types' => CollateralType::where('is_active', true)->orderBy('name')->get(),
            'ladder' => LoanLadder::settings(Tenant::currentId()), 'growth' => ClientCare::rules(Tenant::currentId())['growth'], 'minProfile' => ClientProfile::needed(Tenant::currentId()), 'papers' => LoanPapers::asked(Tenant::currentId()),
            'own' => Client::whereNotNull('loan_limit')->orderBy('first_name')->limit(100)->get(),
        ]);
    }

    public function update(Request $request, LendingLimits $limits): RedirectResponse
    {
        Tenant::require();
        $data = $request->validate([
            'repeat' => ['sometimes', 'required', Rule::in(array_keys(LoanLadder::REPEATS))], 'first' => ['nullable', 'numeric', 'min:0'], 'complete' => ['sometimes', 'required', 'integer', 'between:0,100'], 'growth' => ['sometimes', 'required', 'integer', 'between:0,200'],
            'min_profile' => ['sometimes', 'required', 'integer', 'between:0,100'], 'client_limit' => ['nullable', 'numeric', 'min:1000'], 'cure_days' => ['required', 'integer', 'between:0,365'],
            'types' => ['nullable', 'array'], 'types.*.share' => ['nullable', 'numeric', 'between:0,100'], 'types.*.days' => ['nullable', 'integer', 'between:0,3650'],
            'papers' => ['nullable', 'array:'.implode(',', array_keys(LoanPapers::PAPERS))], 'papers.*' => ['nullable', Rule::in(array_keys(LoanPapers::TIMES))],
            'notice_days' => ['required', 'integer', 'between:1,365'], 'recovery_costs' => ['required', 'string', 'max:1000'],
        ]);
        $limits->save(Tenant::institution(), [
            'client_limit' => isset($data['client_limit']) ? (float) $data['client_limit'] : null, 'cure_days' => (int) $data['cure_days'], 'notice_days' => (int) $data['notice_days'], 'recovery_costs' => $data['recovery_costs'],
            'types' => collect($data['types'] ?? [])->map(fn (array $type) => ['share' => (float) ($type['share'] ?? 100), 'days' => (int) ($type['days'] ?? 0)])->all(),
        ]);
        if (isset($data['repeat'], $data['complete'], $data['growth'])) {
            app(LoanLadder::class)->save(Tenant::currentId(), ['repeat' => $data['repeat'], 'first' => (float) ($data['first'] ?? 0), 'complete' => (int) $data['complete']]);
            $care = ClientCare::rules(Tenant::currentId());
            if ($care['growth'] !== (int) $data['growth']) {
                app(ClientCare::class)->saveRules(Tenant::currentId(), ['growth' => (int) $data['growth']] + $care);
            }
        }
        if (isset($data['min_profile'])) {
            InstitutionSetting::setValue(Tenant::currentId(), ClientProfile::SETTING, (string) (int) $data['min_profile']);
        }
        InstitutionSetting::setValue(Tenant::currentId(), LoanPapers::SETTING, (string) json_encode((object) LoanPapers::clean($data['papers'] ?? [])));
        AuditLog::record('UPDATE', Tenant::institution(), 'LIMITS', 'Changed the lending limits');

        return back()->with('success', 'Saved. The new limits count from the next approval, and collateral is looked at again tonight.');
    }
}
