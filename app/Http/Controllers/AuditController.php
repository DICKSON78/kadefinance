<?php

namespace App\Http\Controllers;

use App\Models\AuditFinding;
use App\Models\Scopes\BranchScope;
use App\Services\AuditChecks;
use App\Services\AuditFindings;
use App\Services\AuditSamples;
use App\Services\AuditSeals;
use App\Services\MoneyTrail;
use App\Services\PdfPaper;
use App\Support\Csv;
use App\Support\Lists;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The desk of the auditor: checks on every record, samples, findings, and proof that the records were not changed. */
class AuditController extends Controller
{
    public function __construct(private readonly AuditChecks $checks, private readonly AuditFindings $findings, private readonly AuditSeals $seals) {}

    public function index(Request $request): View
    {
        $id = $this->institution();
        $period = ReportPeriod::fromRequest($request, 'year');
        if ($request->boolean('again')) {
            Cache::forget($this->key($id, $period));
        }

        return view('audit.index', ['period' => $period, 'checks' => $this->results($id, $period), 'at' => Cache::get($this->key($id, $period))['at'] ?? now()->toDateTimeString(), 'seals' => $this->seals->lastLook($id),
            'open' => AuditFinding::where('status', '!=', 'Closed')->get()]);
    }

    public function check(Request $request, string $check): View|StreamedResponse
    {
        $id = $this->institution();
        $known = AuditChecks::forKind($this->isInsurer());
        abort_unless(isset($known[$check]), 404);
        $period = ReportPeriod::fromRequest($request, 'year');
        $rows = $this->checks->run($check, $id, $period);
        if ($request->query('export') === 'csv') {
            return Csv::download('audit-'.$check.'-'.$period->end->toDateString().'.csv', [['Record', 'What to look at', 'Who', 'Date', 'Amount'], ...$rows->map(fn (array $row) => [$row['what'], $row['detail'], $row['who'], $row['on'], $row['amount']])]);
        }
        $words = array_filter(explode(' ', mb_strtolower(trim((string) $request->string('search')))));
        $shown = $words ? $rows->filter(fn (array $row) => collect($words)->every(fn (string $word) => str_contains(mb_strtolower($row['what'].' '.$row['detail'].' '.$row['who']), $word)))->values() : $rows;

        return view('audit.check', ['key' => $check, 'check' => $known[$check], 'period' => $period, 'all' => $rows, 'rows' => Lists::rowsOf($shown, ['Amount' => '#amount', 'Date' => '@on']), 'raised' => AuditFinding::where('check_key', $check)->latest('id')->get()]);
    }

    public function sample(Request $request, AuditSamples $samples): View|StreamedResponse
    {
        $this->institution();
        $kinds = $this->isInsurer() ? array_diff_key(AuditSamples::KINDS, ['payouts' => 1, 'payments' => 1]) : AuditSamples::KINDS;
        $period = ReportPeriod::fromRequest($request, 'year');
        $data = $request->validate(['kind' => ['nullable', Rule::in(array_keys($kinds))], 'size' => ['nullable', 'integer', 'between:3,200'], 'seed' => ['nullable', 'integer', 'between:1,999999']]);
        $kind = $data['kind'] ?? array_key_first($kinds);
        [$size, $seed] = [(int) ($data['size'] ?? 25), (int) ($data['seed'] ?? random_int(1, 999999))];
        $sample = $samples->pick($kind, $period, $size, $seed);
        if ($request->query('export') === 'csv') {
            return Csv::download("audit-sample-{$kind}-{$seed}.csv", [['Picked', 'Record', 'Papers to see', 'Date', 'Amount', 'Seen', 'Remark'], ...$sample['rows']->map(fn (array $row) => [$row['why'], $row['what'], $row['detail'], $row['on'], $row['amount'], '', ''])]);
        }

        return view('audit.sample', ['kinds' => $kinds, 'kind' => $kind, 'size' => $size, 'seed' => $seed, 'period' => $period, 'sample' => $sample]);
    }

    public function findings(Request $request): View
    {
        $this->institution();
        $all = AuditFinding::get(['id', 'status', 'risk', 'amount', 'answer_by']);

        return view('audit.findings', ['all' => $all, 'status' => $status = in_array($request->query('status'), array_keys(AuditFinding::STATUSES), true) ? $request->query('status') : null,
            'findings' => AuditFinding::with(['creator', 'answerer', 'closer'])->when($status, fn ($query) => $query->where('status', $status))->latest('id')->listing()]);
    }

    public function raise(Request $request): RedirectResponse
    {
        $id = $this->institution();
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'detail' => ['required', 'string', 'max:3000'], 'advice' => ['nullable', 'string', 'max:2000'], 'risk' => ['required', Rule::in(array_keys(AuditFinding::RISKS))],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], 'answer_by' => ['nullable', 'date', 'after_or_equal:today'], 'check_key' => ['nullable', Rule::in(array_keys(AuditChecks::CHECKS))]]);
        $finding = $this->findings->raise($id, $data, $request->user());

        return redirect()->route('audit.findings')->with('success', $finding->finding_no.' written down. Management can answer it now.');
    }

    public function answer(Request $request, AuditFinding $finding): RedirectResponse
    {
        $this->findings->answer($finding, $request->validate(['answer' => ['required', 'string', 'max:3000']])['answer'], $request->user());

        return back()->with('success', 'Answered. The auditor decides whether it is enough.');
    }

    public function close(Request $request, AuditFinding $finding): RedirectResponse
    {
        $this->findings->close($finding, $this->note($request), $request->user());

        return back()->with('success', $finding->finding_no.' is closed.');
    }

    public function reopen(Request $request, AuditFinding $finding): RedirectResponse
    {
        $this->findings->reopen($finding, $this->note($request), $request->user());

        return back()->with('info', $finding->finding_no.' was sent back for another answer.');
    }

    public function seals(Request $request): View
    {
        $id = $this->institution();
        $code = trim((string) $request->string('code'));

        return view('audit.seals', ['look' => $this->seals->lastLook($id), 'code' => $code, 'found' => $code === '' ? null : $this->seals->find($code)]);
    }

    public function look(): RedirectResponse
    {
        $id = $this->institution();
        $this->seals->seal($id);
        $look = $this->seals->verify($id);

        return back()->with($look['whole'] ? 'success' : 'error', $look['whole'] ? 'Every sealed record is as it was written.' : 'A sealed record was changed or removed after it was written.');
    }

    /** The report of the audit: the results of every check, the findings with their answers, and the codes of the seals. */
    public function report(Request $request, MoneyTrail $trail): Response
    {
        $id = $this->institution();
        $period = ReportPeriod::fromRequest($request, 'year');

        return PdfPaper::download('audit.report_pdf', ['institution' => Tenant::institution(), 'period' => $period, 'checks' => $this->results($id, $period), 'places' => $trail->places($id, $period)->filter(fn (array $row) => $row['opening'] != 0 || $row['in'] != 0 || $row['out'] != 0),
            'proof' => $this->isInsurer() ? [] : $trail->proof($id, $period->end->toDateString()), 'look' => $this->seals->lastLook($id), 'by' => $request->user(),
            'findings' => AuditFinding::with(['creator', 'answerer', 'closer'])->where(fn ($query) => $query->where('status', '!=', 'Closed')->orWhereBetween('created_at', [$period->start->startOfDay(), $period->end->endOfDay()]))->orderBy('id')->get()], 'Audit_'.$period->end->toDateString().'.pdf');
    }

    private function note(Request $request): string
    {
        return $request->validate(['note' => ['required', 'string', 'max:1000']])['note'];
    }

    private function key(int $institutionId, ReportPeriod $period): string
    {
        return "audit:{$institutionId}:".implode(':', $period->query());
    }

    /** @return Collection<string, array{group: string, title: string, why: string, risk: string, count: int, amount: float}> Kept for ten minutes, because every record is gone through. */
    private function results(int $institutionId, ReportPeriod $period): Collection
    {
        return collect(Cache::remember($this->key($institutionId, $period), 600, fn () => ['at' => now()->toDateTimeString(), 'checks' => $this->checks->all($institutionId, $period, $this->isInsurer())->all()])['checks']);
    }

    private function isInsurer(): bool
    {
        return (bool) Tenant::institution()?->isInsurer();
    }

    private function institution(): int
    {
        abort_if(BranchScope::branchId() !== null, 403, 'An audit covers the whole institution, and you work in one branch only.');

        return Tenant::require();
    }
}
