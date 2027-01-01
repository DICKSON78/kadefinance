<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\JobApplicant;
use App\Models\JobOpening;
use App\Support\HiringRules;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Vacancies and the people who want them, until one of them has a staff file. */
class JobController extends Controller
{
    public function index(): View
    {
        $openings = JobOpening::with('branch')->withCount(['applicants', 'applicants as hired_count' => fn ($query) => $query->where('stage', 'Hired')])->orderByDesc('status')->latest('id')->get();

        return view('hr.jobs', [
            'openings' => $openings, 'fields' => HiringRules::opening(),
            'interviews' => JobApplicant::with('opening')->where('stage', 'Interview')->where('interview_at', '>=', today())->orderBy('interview_at')->get(),
            'waiting' => JobApplicant::where('stage', 'Applied')->count(),
        ]);
    }

    public function show(JobOpening $opening): View
    {
        $opening->load(['branch', 'applicants' => fn ($query) => $query->with('documents', 'employee')->orderByDesc('score')->orderBy('first_name')]);

        return view('hr.job', ['opening' => $opening, 'stages' => $opening->applicants->countBy('stage')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $opening = JobOpening::create([...$request->validate(HiringRules::rules(HiringRules::opening())), 'status' => 'Open', 'institution_id' => Tenant::require(), 'created_by' => $request->user()->id]);
        AuditLog::record('CREATE', $opening, null, "Vacancy opened: {$opening->title}");

        return redirect()->route('hr.jobs.show', $opening)->with('success', 'Vacancy opened.');
    }

    public function toggle(JobOpening $opening): RedirectResponse
    {
        $opening->update(['status' => $opening->status === 'Open' ? 'Closed' : 'Open']);
        AuditLog::record('UPDATE', $opening, null, "Vacancy {$opening->title} ".strtolower($opening->status));

        return back()->with('success', $opening->status === 'Open' ? 'Open again.' : 'Closed.');
    }

    public function applicant(Request $request, JobOpening $opening): RedirectResponse
    {
        if ($opening->status !== 'Open') {
            throw new \DomainException('This vacancy is closed.');
        }
        $data = $request->validate([...HiringRules::rules(HiringRules::applicant()), 'file' => ['nullable', ...Document::fileRules()]]);
        $applicant = DB::transaction(function () use ($request, $opening, $data): JobApplicant {
            $applicant = $opening->applicants()->create([...array_diff_key($data, ['file' => 1]), 'stage' => 'Applied', 'institution_id' => $opening->institution_id, 'created_by' => $request->user()->id]);
            $request->hasFile('file') && Document::attach($applicant, $request->file('file'), 'Curriculum vitae');
            AuditLog::record('CREATE', $applicant, null, "{$applicant->full_name} applied for {$opening->title}");

            return $applicant;
        });

        return back()->with('success', "{$applicant->full_name} added.");
    }

    public function stage(Request $request, JobApplicant $applicant): RedirectResponse
    {
        abort_if($applicant->employee_id !== null, 409, 'This person was already hired.');
        $applicant->update($request->validate([
            'stage' => ['required', Rule::in(HiringRules::stages())], 'interview_at' => ['nullable', 'required_if:stage,Interview', 'date'],
            'score' => ['nullable', 'integer', 'between:0,100'], 'note' => ['nullable', 'string', 'max:1000'],
        ]));
        AuditLog::record('UPDATE', $applicant, null, $applicant->full_name.AuditLog::changes($applicant));

        return back()->with('success', "{$applicant->full_name}: {$applicant->stage}.");
    }
}
