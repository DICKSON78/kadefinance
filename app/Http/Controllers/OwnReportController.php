<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SavedReport;
use App\Services\OwnReports;
use App\Support\Csv;
use App\Support\ReportSources;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reports that the staff put together themselves. */
class OwnReportController extends Controller
{
    public function __construct(private readonly OwnReports $reports) {}

    public function index(Request $request): View
    {
        $sources = ReportSources::for($request->user());

        return view('reports.own.index', ['reports' => SavedReport::with('author')->whereIn('source', array_keys($sources))->where(fn ($query) => $query->where('for_all', true)->orWhere('created_by', $request->user()->id))->orderBy('name')->get(), 'sources' => $sources]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new SavedReport(['source' => 'loans', 'columns' => ['loan_no', 'client_name', 'paid_out', 'owed', 'days_late'], 'filters' => [], 'group_by' => [], 'for_all' => true]));
    }

    public function edit(Request $request, SavedReport $report): View
    {
        $this->ensureMine($request, $report);

        return $this->form($request, $report);
    }

    public function store(Request $request): RedirectResponse
    {
        $report = new SavedReport([...$this->data($request), 'institution_id' => Tenant::currentId(), 'created_by' => $request->user()->id]);
        $this->ensureWorks($report);
        $report->save();
        AuditLog::record('CREATE', $report, $report->name, 'Own report added');

        return redirect()->route('reports.own.show', $report);
    }

    public function update(Request $request, SavedReport $report): RedirectResponse
    {
        $this->ensureMine($request, $report);
        $report->fill($this->data($request));
        $this->ensureWorks($report);
        $report->save();
        AuditLog::record('UPDATE', $report, $report->name, 'Own report changed');

        return redirect()->route('reports.own.show', $report)->with('success', 'Saved.');
    }

    public function show(Request $request, SavedReport $report): View|StreamedResponse
    {
        abort_unless($report->for_all || $report->created_by === $request->user()->id || $request->user()->isAdministrator(), 404);
        abort_unless(isset(ReportSources::for($request->user())[$report->source]), 403, 'You may not look into '.strtolower(ReportSources::all()[$report->source]['name'] ?? 'this').'.');
        $answers = $request->validate(['ask' => ['nullable', 'array'], 'ask.*' => ['nullable', 'string', 'max:255']])['ask'] ?? [];

        if ($request->query('export') === 'csv') {
            return Csv::download(Str::slug($report->name).'-'.today()->toDateString().'.csv', $this->reports->lines($report, $answers));
        }

        return view('reports.own.show', ['report' => $report, 'result' => $this->reports->run($report, $answers), 'answers' => $answers, 'source' => ReportSources::find($report->source), 'mine' => $report->created_by === $request->user()->id || $request->user()->isAdministrator()]);
    }

    public function destroy(Request $request, SavedReport $report): RedirectResponse
    {
        $this->ensureMine($request, $report);
        $report->delete();
        AuditLog::record('DELETE', $report, $report->name, 'Own report removed');

        return redirect()->route('reports.own')->with('success', 'Removed.');
    }

    private function form(Request $request, SavedReport $report): View
    {
        $sources = collect(ReportSources::for($request->user()))->map(fn (array $source, string $key) => [
            'name' => $source['name'], 'columns' => collect(ReportSources::find($key)['columns'])->map(fn (array $column) => ['label' => $column[0], 'type' => $column[2]])->all(),
        ]);

        return view('reports.own.form', ['report' => $report, 'sources' => $sources, 'tests' => collect(OwnReports::TESTS)->map(fn (array $test) => ['label' => $test[0], 'types' => $test[1]])]);
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'source' => ['required', Rule::in(array_keys(ReportSources::for($request->user())))],
            'columns' => ['required', 'array', 'min:1', 'max:30'],
            'columns.*' => ['string', 'max:60'],
            'group_by' => ['nullable', 'array', 'max:3'],
            'group_by.*' => ['string', 'max:60'],
            'filters' => ['nullable', 'array', 'max:15'],
            'filters.*.column' => ['required', 'string', 'max:60'],
            'filters.*.test' => ['required', Rule::in(array_keys(OwnReports::TESTS))],
            'filters.*.value' => ['nullable', 'string', 'max:255'],
            'filters.*.ask' => ['nullable', 'boolean'],
            'sort_by' => ['nullable', 'string', 'max:60'],
            'sort_down' => ['nullable', 'boolean'],
            'for_all' => ['nullable', 'boolean'],
        ], ['columns.required' => 'Choose at least one column.']);

        return [
            ...$data, 'columns' => array_values(array_unique($data['columns'])), 'group_by' => array_values(array_unique($data['group_by'] ?? [])),
            'filters' => array_map(fn (array $filter) => ['column' => $filter['column'], 'test' => $filter['test'], 'value' => $filter['value'] ?? null, 'ask' => (bool) ($filter['ask'] ?? false)], array_values($data['filters'] ?? [])),
            'sort_down' => (bool) ($data['sort_down'] ?? false), 'for_all' => (bool) ($data['for_all'] ?? false),
        ];
    }

    private function ensureWorks(SavedReport $report): void
    {
        if ($problem = $this->reports->problem($report)) {
            throw ValidationException::withMessages(['columns' => $problem]);
        }
    }

    private function ensureMine(Request $request, SavedReport $report): void
    {
        abort_unless($report->created_by === $request->user()->id || $request->user()->isAdministrator(), 403, 'Only whoever made this report, or a director, can change it.');
    }
}
