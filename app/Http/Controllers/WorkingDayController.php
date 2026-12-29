<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Holiday;
use App\Models\InstitutionSetting;
use App\Services\WorkingDays;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Working days and holidays of the institution. */
class WorkingDayController extends Controller
{
    public function __construct(private readonly WorkingDays $days) {}

    public function index(): View
    {
        return view('settings.working_days', [
            'settings' => WorkingDays::settings(Tenant::institution()->id), 'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'holidays' => Holiday::with('branch')->orderByDesc('starts_on')->paginate(25),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['days' => ['required', 'array', 'min:1'], 'days.*' => ['integer', 'between:1,7'], 'move' => ['required', 'in:'.implode(',', array_keys(WorkingDays::MOVES))]]);
        InstitutionSetting::setValue(Tenant::institution()->id, WorkingDays::SETTING, json_encode(['days' => array_values(array_unique(array_map('intval', $data['days']))), 'move' => $data['move']]));
        AuditLog::record('UPDATE', Tenant::institution(), Tenant::institution()->code, 'Working days changed');

        return back()->with('success', 'Saved. New schedules follow it.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'], 'branch_id' => ['nullable', Tenant::exists('branches')]]);
        $holiday = Holiday::create([...$data, 'ends_on' => $data['ends_on'] ?? $data['starts_on'], 'institution_id' => Tenant::institution()->id, 'created_by' => $request->user()->id]);
        $moved = $this->days->moveInstallments($holiday);
        AuditLog::record('CREATE', $holiday, $holiday->name, 'Holiday added'.($moved ? ", {$moved} installment(s) moved" : ''));

        return back()->with('success', $moved ? "Saved. {$moved} installment(s) that fell on it moved." : 'Saved.');
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();
        AuditLog::record('DELETE', $holiday, $holiday->name, 'Holiday removed');

        return back()->with('success', 'Removed. Installments that already moved keep their dates.');
    }
}
