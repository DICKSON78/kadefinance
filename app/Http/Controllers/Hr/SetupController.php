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
            'advance_times' => ['sometimes', 'required', 'numeric', 'between:0,24'], 'advance_part' => ['sometimes', 'required', 'integer', 'between:1,100'], 'rest_minutes' => ['sometimes', 'required', 'integer', 'between:0,180'],
            'slip_email' => ['nullable', 'boolean'], 'slip_sms' => ['nullable', 'boolean'], 'slip_language' => ['sometimes', 'required', 'in:en,sw'],
        ]);
        $old = PayRules::settings(Tenant::require());
        $new = ['week' => (int) $data['week'], 'sector' => $data['sector'], 'loan_rate' => isset($data['loan_rate']) ? (float) $data['loan_rate'] : null, 'heslb_day' => (int) $data['heslb_day'],
            'advance_times' => (float) ($data['advance_times'] ?? $old['advance_times']), 'advance_part' => (int) ($data['advance_part'] ?? $old['advance_part']), 'rest_minutes' => (int) ($data['rest_minutes'] ?? $old['rest_minutes']),
            // An empty box is not sent, so these two count only when the page that holds them was sent.
            'slip_email' => isset($data['advance_times']) ? $request->boolean('slip_email') : $old['slip_email'], 'slip_sms' => isset($data['advance_times']) ? $request->boolean('slip_sms') : $old['slip_sms'], 'slip_language' => $data['slip_language'] ?? $old['slip_language']];
        PayRules::save(Tenant::require(), $new);
        $payroll->refreshDrafts();
        AuditLog::record('UPDATE', Tenant::institution(), null, 'Payroll setup: '.collect($new)->filter(fn ($value, string $key) => $value != $old[$key])->map(fn ($value, string $key) => "{$key} ".(is_bool($old[$key]) ? ($old[$key] ? 'on' : 'off') : ($old[$key] ?? 'none')).' to '.(is_bool($value) ? ($value ? 'on' : 'off') : ($value ?? 'none')))->implode(', '));

        return back()->with('success', 'Saved. Salaries still in draft follow it.');
    }
}
