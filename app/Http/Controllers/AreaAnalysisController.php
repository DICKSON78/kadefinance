<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Services\AreaAnalysis;
use App\Support\Locations;
use App\Support\ReportPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Where the clients live, and how lending and saving go in each region, district, ward and street. */
class AreaAnalysisController extends Controller
{
    private const COLUMNS = [
        'clients' => 'Clients', 'women' => 'Women', 'men' => 'Men', 'new' => 'New clients', 'loans' => 'Loans paid out', 'disbursed' => 'Money lent',
        'collected' => 'Collected', 'borrowers' => 'Borrowers today', 'portfolio' => 'Loans outstanding', 'at_risk' => 'Outstanding on late loans', 'par' => 'PAR %', 'savings' => 'Savings today',
    ];

    public function __invoke(Request $request): View|StreamedResponse
    {
        $request->validate(['branch' => ['nullable', 'integer'], 'region' => ['nullable', 'integer'], 'district' => ['nullable', 'integer'], 'ward' => ['nullable', 'integer']]);

        $branches = Branch::orderBy('name')->get(['id', 'name']);
        $branchId = $request->filled('branch') ? $request->integer('branch') : null;
        abort_if($branchId !== null && ! $branches->contains('id', $branchId), 404);

        $period = ReportPeriod::fromRequest($request);
        $inside = $this->opened($request);
        $analysis = new AreaAnalysis($period, $inside, $branchId);
        $rows = $analysis->rows();

        if ($request->query('export') === 'csv') {
            return $this->download($rows, $analysis->level, $inside, $period);
        }

        return view('reports.areas', [
            'period' => $period,
            'branches' => $branches,
            'branch' => $branches->firstWhere('id', $branchId),
            'inside' => $inside,
            'level' => $analysis->level,
            'rows' => $rows,
            'total' => $analysis->total($rows),
            'institutions' => $request->user()->isSuperAdmin() ? $analysis->institutions() : null,
        ]);
    }

    /** @return array<string, Model> The places in the address bar, each checked to lie in the one before it. */
    private function opened(Request $request): array
    {
        $inside = [];
        foreach (['region', 'district', 'ward'] as $level) {
            if (! $request->filled($level)) {
                break;
            }
            $parent = Locations::parent($level);
            $inside[$level] = Locations::LEVELS[$level]['model']::query()
                ->when($parent, fn ($query) => $query->where($parent.'_id', $inside[$parent]->id))
                ->findOrFail($request->integer($level));
        }

        return $inside;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<string, Model>  $inside
     */
    private function download(Collection $rows, string $level, array $inside, ReportPeriod $period): StreamedResponse
    {
        $name = Str::slug(implode(' ', ['areas', ...array_map(fn ($place) => $place->name, array_values($inside)), ...array_values($period->query())])).'.csv';

        return response()->streamDownload(function () use ($rows, $level, $inside): void {
            $file = fopen('php://output', 'w');
            fputcsv($file, [...array_map(fn (string $above) => Locations::LEVELS[$above]['label'], array_keys($inside)), Locations::LEVELS[$level]['label'], ...array_values(self::COLUMNS)]);
            foreach ($rows as $row) {
                fputcsv($file, [...array_map(fn ($place) => $place->name, array_values($inside)), $row['name'], ...array_map(fn (string $figure) => $row[$figure], array_keys(self::COLUMNS))]);
            }
            fclose($file);
        }, $name, ['Content-Type' => 'text/csv']);
    }
}
