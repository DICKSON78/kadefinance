<?php

namespace App\Http\Controllers\Insurance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\InstitutionSetting;
use App\Services\Insurance\Solvency;
use App\Services\PdfPaper;
use App\Support\Csv;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SolvencyController extends Controller
{
    public function index(Solvency $solvency): View
    {
        $id = Tenant::require();
        $quarters = collect(Solvency::quarters(4))->reverse()->map(fn (CarbonImmutable $end): array => $solvency->at($id, $end))->values();

        return view('insurer.reports.solvency', ['now' => $solvency->at($id, CarbonImmutable::today()), 'quarters' => $quarters, 'choices' => Solvency::quarters()]);
    }

    /** A summary of one quarter to fill in the return from. */
    public function quarter(Request $request, Solvency $solvency): Response|StreamedResponse
    {
        $ends = collect(Solvency::quarters())->map->toDateString()->all();
        $data = $request->validate(['end' => ['required', Rule::in($ends)], 'as' => ['required', Rule::in(['pdf', 'csv'])]]);
        $end = CarbonImmutable::parse($data['end']);
        $facts = $solvency->quarter(Tenant::require(), $end);
        $name = 'Quarter_'.$end->format('Y').'_Q'.$end->quarter;

        return $data['as'] === 'pdf'
            ? PdfPaper::show('insurer.reports.quarter_pdf', $facts + ['institution' => Tenant::institution()], $name.'.pdf')
            : Csv::download($name.'.csv', $this->rows($facts));
    }

    public function leftOut(Request $request): RedirectResponse
    {
        $id = Tenant::require();
        $codes = $request->validate(['accounts' => ['nullable', 'array'], 'accounts.*' => ['string', Rule::exists('coas', 'code')->where('institution_id', $id)->where('type', 'Asset')]])['accounts'] ?? [];
        InstitutionSetting::setValue($id, Solvency::LEFT_OUT, json_encode(array_values($codes)));
        AuditLog::record('UPDATE', Tenant::institution(), Tenant::institution()->code, 'Assets left out of solvency: '.(Coa::whereIn('code', $codes)->pluck('name')->implode(', ') ?: 'none'));

        return back()->with('success', 'Saved. The figures are worked out again.');
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return list<list<mixed>>
     */
    private function rows(array $facts): array
    {
        ['place' => $place, 'totals' => $totals, 'period' => $period] = $facts;
        $columns = ['policies' => 'Policies', 'written' => 'Premium written', 'ceded' => 'Ceded to reinsurers', 'earned' => 'Earned', 'commission' => 'Commission', 'claims' => 'Claims', 'incurred' => 'Claims cost', 'recovered' => "Reinsurers' part", 'paid' => 'Claims paid', 'loss_ratio' => 'Loss ratio %'];
        $line = fn (string $name, array $row): array => [$name, ...array_map(fn (string $key) => $row[$key], array_keys($columns))];

        return [
            ['Quarter', $period->start->toDateString(), $period->end->toDateString()], [],
            ['Class of business', ...array_values($columns)],
            ...$facts['rows']->map(fn (array $row, string $name): array => $line($name, $row))->values()->all(), $line('Total', $totals), [],
            ['Solvency on '.$period->end->toDateString(), 'TZS'],
            ...$place['assets']->map(fn (array $row): array => ['Asset: '.$row['name'].($row['counts'] ? '' : ' (not counted)'), $row['amount']])->all(),
            ['Asset: reserves not posted yet', $place['unposted_assets']], ['Assets that count', $place['owned']],
            ...$place['liabilities']->map(fn (array $row): array => ['Liability: '.$row['name'], $row['amount']])->all(),
            ['Liability: reserves not posted yet', $place['unposted_liabilities']], ['Liabilities', $place['owed']],
            ['Assets above liabilities', $place['over']], ['Net premium of 12 months', $place['net']], ['Needed ('.Solvency::SHARE.'%)', $place['needed']], ['Above or below what is needed', $place['spare']],
        ];
    }
}
