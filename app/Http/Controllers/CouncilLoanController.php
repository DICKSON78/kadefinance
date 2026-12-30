<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Group;
use App\Models\InstitutionSetting;
use App\Services\GroupReadiness;
use App\Services\PdfPaper;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Which savings groups are ready for a council loan, and the report the council reads. */
class CouncilLoanController extends Controller
{
    public const STATUSES = ['ready' => 'Ready to apply', 'incomplete' => 'Information missing', 'not_yet' => 'Not yet eligible'];

    public function __construct(private readonly GroupReadiness $readiness) {}

    public function index(Request $request): View|StreamedResponse
    {
        $rank = array_flip(array_keys(self::STATUSES));
        $assessments = $this->readiness->forGroups(Group::where('is_vicoba', true)->where('is_active', true)->orderBy('name')->get())
            ->sortBy([
                fn (array $a, array $b) => $rank[$a['status']] <=> $rank[$b['status']],
                fn (array $a, array $b) => $b['met'] <=> $a['met'],
                fn (array $a, array $b) => $b['strong'] <=> $a['strong'],
            ])->values();

        if ($request->query('view') === 'csv') {
            return $this->csv($assessments->all());
        }

        return view('vicoba.council.index', [
            'assessments' => $assessments,
            'statuses' => self::STATUSES,
            'counts' => $assessments->countBy('status'),
            'limits' => $this->readiness->limits(Tenant::currentId()),
        ]);
    }

    public function show(Request $request, Group $group): View|Response
    {
        abort_unless($group->is_vicoba, 404);

        $data = [
            'group' => $group->load('institution', 'branch', 'center'),
            'assessment' => $this->readiness->assess($group),
            'statuses' => self::STATUSES,
            'sources' => config('council_loans.sources'),
        ];

        if ($request->query('view') === 'pdf') {
            return PdfPaper::show('vicoba.council.pdf', $data, $group->code.'_council_loan.pdf');
            $dompdf->loadHtml(view('vicoba.council.pdf', $data)->render());
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            return response($dompdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$group->code.'_council_loan.pdf"',
            ]);
        }

        return view('vicoba.council.show', $data);
    }

    public function update(Request $request, Group $group): RedirectResponse
    {
        abort_unless($group->is_vicoba, 404);

        $data = $request->validate([
            'category' => ['nullable', Rule::in(array_keys(config('council_loans.categories')))],
            'council' => ['nullable', 'string', 'max:120'],
            'ward' => ['nullable', 'string', 'max:120'],
            'registration_no' => ['nullable', 'string', 'max:60'],
            'registered_at' => ['nullable', 'date', 'before_or_equal:today'],
            'tin' => ['nullable', 'string', 'max:30'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_account_no' => ['nullable', 'string', 'max:40'],
            'constitution' => ['nullable', 'boolean'],
            'activity' => ['nullable', 'string', 'max:500'],
            'loan_purpose' => ['nullable', 'string', 'max:1000'],
            'amount_requested' => ['nullable', 'numeric', 'min:1'],
            'owes_council' => ['nullable', 'boolean'],
        ]);

        $data['constitution'] = $request->boolean('constitution') ?: null;
        $data['owes_council'] = $request->filled('owes_council') ? $request->boolean('owes_council') : null;
        $group->update(['council_profile' => array_filter($data, fn ($value) => $value !== null)]);
        $this->audit($request, $group, 'Updated the council loan details of '.$group->name);

        return back()->with('success', 'Council loan details saved.');
    }

    /** Two facts only the members know: disability and formal employment. */
    public function members(Request $request, Group $group): RedirectResponse
    {
        abort_unless($group->is_vicoba, 404);

        $request->validate([
            'members' => ['required', 'array'],
            'members.*.has_disability' => ['nullable', 'boolean'],
            'members.*.is_formally_employed' => ['nullable', 'boolean'],
        ]);

        $answer = fn (?string $value) => $value === null || $value === '' ? null : (bool) $value;
        $clients = Client::whereIn('id', $group->vicobaMembers()->pluck('client_id'))->get()->keyBy('id');

        foreach ($request->input('members') as $clientId => $answers) {
            $clients->get($clientId)?->update([
                'has_disability' => $answer($answers['has_disability'] ?? null),
                'is_formally_employed' => $answer($answers['is_formally_employed'] ?? null),
            ]);
        }

        $this->audit($request, $group, 'Updated the member details of '.$group->name.' for a council loan');

        return back()->with('success', 'Member details saved.');
    }

    /** Councils differ, so an institution can set the limits its own council uses. */
    public function limits(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'min_members' => ['required', 'integer', 'min:1', 'max:200'],
            'youth_max_age' => ['required', 'integer', 'min:'.(config('council_loans.youth_min_age') + 1), 'max:60'],
        ]);

        if (! $institutionId = Tenant::currentId()) {
            return back()->with('error', 'Choose an institution first.');
        }

        foreach ($data as $key => $value) {
            InstitutionSetting::setValue($institutionId, 'council_'.$key, (string) $value);
        }

        return back()->with('success', 'Limits saved.');
    }

    /** @param  list<array<string, mixed>>  $assessments */
    private function csv(array $assessments): StreamedResponse
    {
        return response()->streamDownload(function () use ($assessments): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Group', 'Code', 'Category', 'Council', 'Ward', 'Status', 'Requirements met', 'Requirements', 'Strong results', 'Results measured', 'Saved per month (TZS)', 'Amount requested (TZS)', 'Still needed'], escape: '');
            foreach ($assessments as $row) {
                $profile = $row['group']->council_profile ?? [];
                $open = array_filter($row['requirements'], fn (array $item) => in_array($item['state'], ['missing', 'not_met'], true));
                fputcsv($out, array_map($this->plain(...), [
                    $row['group']->name, $row['group']->code, $row['category'] ?? '', $profile['council'] ?? '', $profile['ward'] ?? '',
                    self::STATUSES[$row['status']], $row['met'], count($row['requirements']), $row['strong'], $row['measured'],
                    $row['savings']['monthly'], $row['savings']['requested'] ?? '', implode('; ', array_column($open, 'label')),
                ]), escape: '');
            }
            fclose($out);
        }, 'council-loan-readiness.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Typed text that starts like a formula would run when the file opens in a spreadsheet. */
    private function plain(string|int|float $value): string|int|float
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    private function audit(Request $request, Group $group, string $summary): void
    {
        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->name,
            'action' => 'UPDATE', 'entity_type' => 'VicobaGroup',
            'entity_id' => $group->id, 'entity_code' => $group->code,
            'summary' => $summary,
            'ip_address' => $request->ip(), 'user_agent' => $request->header('User-Agent'),
            'institution_id' => $group->institution_id,
        ]);
    }
}
