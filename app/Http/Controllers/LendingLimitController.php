<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\CollateralType;
use App\Services\LendingLimits;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** How much one borrower may owe, and how far each kind of collateral counts. */
class LendingLimitController extends Controller
{
    public function index(): View
    {
        abort_unless(Tenant::currentId() !== null, 404);

        return view('loans.limits', [
            'settings' => LendingLimits::settings(Tenant::currentId()), 'types' => CollateralType::where('is_active', true)->orderBy('name')->get(),
            'own' => Client::whereNotNull('loan_limit')->orderBy('first_name')->limit(100)->get(),
        ]);
    }

    public function update(Request $request, LendingLimits $limits): RedirectResponse
    {
        abort_unless(Tenant::currentId() !== null, 404);
        $data = $request->validate([
            'client_limit' => ['nullable', 'numeric', 'min:1000'], 'cure_days' => ['required', 'integer', 'between:0,365'],
            'types' => ['nullable', 'array'], 'types.*.share' => ['nullable', 'numeric', 'between:0,100'], 'types.*.days' => ['nullable', 'integer', 'between:0,3650'],
        ]);
        $limits->save(Tenant::institution(), [
            'client_limit' => isset($data['client_limit']) ? (float) $data['client_limit'] : null, 'cure_days' => (int) $data['cure_days'],
            'types' => collect($data['types'] ?? [])->map(fn (array $type) => ['share' => (float) ($type['share'] ?? 100), 'days' => (int) ($type['days'] ?? 0)])->all(),
        ]);
        AuditLog::record('UPDATE', Tenant::institution(), 'LIMITS', 'Changed the lending limits');

        return back()->with('success', 'Saved. The new limits count from the next approval, and collateral is looked at again tonight.');
    }
}
