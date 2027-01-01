<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PayrollEmployee;
use App\Models\StaffAppraisal;
use App\Models\User;
use App\Services\Alerts;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The work of each employee in a period: goals, the employee's own marks, the reviewer's marks, and the employee's answer. */
class AppraisalController extends Controller
{
    public function index(Request $request): View
    {
        $period = $request->query('period');
        $all = StaffAppraisal::with('employee', 'reviewer')->latest('ends_on')->latest('id')->get();
        $shown = $period ? $all->where('title', $period) : $all;

        return view('hr.appraisals', [
            'appraisals' => $shown, 'periods' => $all->pluck('title')->unique()->values(), 'period' => $period, 'stages' => $shown->countBy(fn (StaffAppraisal $one) => $one->stage()),
            'average' => $shown->whereNotNull('score')->avg('score'),
            'employees' => PayrollEmployee::where('status', 'Active')->orderBy('first_name')->get(),
            'reviewers' => User::where('institution_id', Tenant::currentId())->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, StaffAppraisal $appraisal): View
    {
        $this->ensureReviewer($request, $appraisal);

        return view('hr.appraisal', ['appraisal' => $appraisal->load('employee', 'reviewer')]);
    }

    /** The same goals for everybody chosen. */
    public function store(Request $request, Alerts $alerts): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'], 'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after:starts_on'],
            'employees' => ['nullable', 'array'], 'employees.*' => [Tenant::exists('payroll_employees')], 'reviewer_id' => ['nullable', Tenant::exists('users')],
            'goals' => ['required', 'array', 'min:1', 'max:12'], 'goals.*.name' => ['required', 'string', 'max:255'], 'goals.*.weight' => ['required', 'integer', 'between:1,100'],
        ], [], ['goals.*.name' => 'goal', 'goals.*.weight' => 'weight']);
        $goals = array_map(fn (array $goal) => ['name' => $goal['name'], 'weight' => (int) $goal['weight']], array_values($data['goals']));
        if (array_sum(array_column($goals, 'weight')) !== 100) {
            throw ValidationException::withMessages(['goals' => 'The weights must add up to 100. They add up to '.array_sum(array_column($goals, 'weight')).'.']);
        }
        $employees = PayrollEmployee::where('status', 'Active')->when($data['employees'] ?? null, fn ($query, $ids) => $query->whereKey($ids))->get();
        $made = DB::transaction(fn () => $employees->map(fn (PayrollEmployee $employee) => StaffAppraisal::firstOrCreate(
            ['employee_id' => $employee->id, 'title' => $data['title'], 'starts_on' => $data['starts_on'].' 00:00:00'],
            ['institution_id' => $employee->institution_id, 'ends_on' => $data['ends_on'], 'goals' => $goals, 'reviewer_id' => $data['reviewer_id'] ?? null, 'created_by' => $request->user()->id],
        ))->filter->wasRecentlyCreated);
        if ($made->isNotEmpty()) {
            AuditLog::record('CREATE', $made->first(), $data['title'], "Appraisal {$data['title']} opened for {$made->count()} employees");
            $made->each(fn (StaffAppraisal $one) => $alerts->appraisal($one, 'Mark your own work', "{$one->title}: give each goal a mark before your reviewer does."));
        }

        return redirect()->route('hr.appraisals', ['period' => $data['title']])->with($made->isEmpty() ? 'error' : 'success', $made->isEmpty() ? 'They already have this appraisal.' : "Opened for {$made->count()} employees.");
    }

    public function review(Request $request, StaffAppraisal $appraisal, Alerts $alerts): RedirectResponse
    {
        $this->ensureReviewer($request, $appraisal);
        abort_if($appraisal->seen_at !== null, 409, 'The employee has already answered this review.');
        abort_if($appraisal->employee->user_id === $request->user()->id, 403, 'Nobody reviews their own work.');
        $data = $request->validate(['marks' => ['required', 'array'], 'marks.*' => ['required', 'integer', 'between:1,5'], 'note' => ['required', 'string', 'max:2000']]);
        $appraisal->goals = array_map(fn (array $goal, int $at) => [...$goal, 'mark' => (int) ($data['marks'][$at] ?? abort(422, 'Give every goal a mark.'))], $appraisal->goals, array_keys($appraisal->goals));
        $appraisal->fill(['score' => $appraisal->weighted('mark'), 'review_note' => $data['note'], 'reviewer_id' => $request->user()->id, 'reviewed_at' => now()])->save();
        AuditLog::record('UPDATE', $appraisal, $appraisal->employee->emp_no, "{$appraisal->title} of {$appraisal->employee->full_name}: {$appraisal->score} of 5");
        $alerts->appraisal($appraisal, 'Your review is ready', "{$appraisal->title}: {$appraisal->score} of 5. Read it and write your answer.");

        return ($request->user()->can('hr.manage') ? redirect()->route('hr.appraisals', ['period' => $appraisal->title]) : redirect()->route('hr.me'))->with('success', "Saved. {$appraisal->employee->full_name} is asked to read it.");
    }

    /** Whoever was named to review, or whoever keeps the staff files. */
    private function ensureReviewer(Request $request, StaffAppraisal $appraisal): void
    {
        abort_unless($appraisal->reviewer_id === $request->user()->id || $request->user()->can('hr.manage'), 403);
    }
}
