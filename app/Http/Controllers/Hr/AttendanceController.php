<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\PayrollEmployee;
use App\Models\PayrollLeave;
use App\Models\StaffAttendance;
use App\Services\Payroll;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['day' => ['nullable', 'date', 'before_or_equal:today']]);
        $day = CarbonImmutable::parse($request->query('day') ?? today());
        $date = $day->toDateString();
        $employees = PayrollEmployee::where('status', 'Active')
            ->where(fn ($query) => $query->whereNull('joining_date')->orWhereDate('joining_date', '<=', $date))
            ->orderBy('first_name')->get();
        $month = StaffAttendance::whereDate('day', '>=', $day->startOfMonth())->whereDate('day', '<=', $day->endOfMonth())
            ->selectRaw('employee_id, status, COUNT(*) as total')->groupBy('employee_id', 'status')->get();

        return view('hr.attendance', [
            'day' => $day,
            'holiday' => Holiday::whereNull('branch_id')->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->first(),
            'employees' => $employees,
            'entries' => StaffAttendance::whereDate('day', $date)->get()->keyBy('employee_id'),
            'away' => PayrollLeave::where('status', 'Approved')->whereDate('leave_from', '<=', $date)->whereDate('leave_to', '>=', $date)->get()->keyBy('employee_id'),
            'month' => $month->groupBy('employee_id')->map->pluck('total', 'status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'day' => ['required', 'date', 'before_or_equal:today'],
            'staff' => ['required', 'array'],
            'staff.*.status' => ['nullable', Rule::in(StaffAttendance::STATUSES)],
            'staff.*.time_in' => ['nullable', 'date_format:H:i'],
            'staff.*.time_out' => ['nullable', 'date_format:H:i'],
            'staff.*.note' => ['nullable', 'string', 'max:255'],
        ]);
        $employees = PayrollEmployee::whereKey(array_keys($data['staff']))->get()->keyBy('id');

        DB::transaction(function () use ($data, $employees, $request): void {
            foreach ($data['staff'] as $id => $entry) {
                $employee = $employees->get($id);

                if (! $employee) {
                    continue;
                }

                $existing = $employee->attendances()->whereDate('day', $data['day'])->first();

                if (empty($entry['status'])) {
                    $existing?->delete();

                    continue;
                }

                ($existing ?? $employee->attendances()->make(['day' => $data['day'], 'institution_id' => $employee->institution_id, 'created_by' => $request->user()->id]))
                    ->fill([
                        'status' => $entry['status'],
                        'time_in' => $entry['status'] === 'Absent' ? null : ($entry['time_in'] ?? null),
                        'time_out' => $entry['status'] === 'Absent' ? null : ($entry['time_out'] ?? null),
                        'note' => $entry['note'] ?? null,
                    ])->save();
            }
        });

        $day = CarbonImmutable::parse($data['day']);
        $late = collect($data['staff'])->filter(fn (array $entry) => ($entry['status'] ?? null) === 'Absent')->keys()
            ->filter(fn (int $id) => $employees->has($id) && app(Payroll::class)->closedMonths($id, $day, $day) !== [])->map(fn (int $id) => $employees[$id]->full_name);

        return back()->with('success', 'Attendance saved.'.($late->isNotEmpty() ? " The {$day->format('F')} salary of {$late->implode(', ')} is already approved, so the absence does not change it." : ''));
    }
}
