<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Holiday;
use App\Services\Payroll;
use App\Support\PayRules;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What the institution chooses about pay: its week, its sector, and the rates and days the law leaves to be looked up. */
class SetupController extends Controller
{
    public function index(): View
    {
        return view('hr.setup', ['settings' => PayRules::settings(Tenant::require()), 'holidays' => Holiday::with('branch')->whereDate('ends_on', '>=', today()->startOfYear())->orderBy('starts_on')->get()]);
    }

    public function update(Request $request, Payroll $payroll): RedirectResponse
    {
        $data = $request->validate([
            'week' => ['required', 'integer', 'in:5,6'], 'sector' => ['required', Rule::in(array_keys(PayRules::MINIMUM))],
            'loan_rate' => ['nullable', 'numeric', 'between:0,100'], 'heslb_day' => ['required', 'integer', 'between:1,31'],
        ]);
        $old = PayRules::settings(Tenant::require());
        $new = ['week' => (int) $data['week'], 'sector' => $data['sector'], 'loan_rate' => isset($data['loan_rate']) ? (float) $data['loan_rate'] : null, 'heslb_day' => (int) $data['heslb_day']];
        PayRules::save(Tenant::require(), $new);
        $payroll->refreshDrafts();
        AuditLog::record('UPDATE', Tenant::institution(), null, 'Payroll setup: '.collect($new)->filter(fn ($value, string $key) => $value != $old[$key])->map(fn ($value, string $key) => "{$key} ".($old[$key] ?? 'none').' to '.($value ?? 'none'))->implode(', '));

        return back()->with('success', 'Saved. Salaries still in draft follow it.');
    }
}
