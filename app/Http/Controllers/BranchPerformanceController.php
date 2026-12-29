<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Institution;
use App\Services\BranchPerformance;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Branches compared: totals, leaders, map, ranking and trends, or one branch in depth. */
class BranchPerformanceController extends Controller
{
    /** A branch keeps its colour on every chart, whatever its rank. */
    private const COLORS = ['#8FC1E3', '#F69872', '#FCC077', '#6E72A8', '#5FA88A', '#C65D7B', '#3E7CB1', '#A0693D'];

    /** With many branches, charts show only the best ones. */
    private const MOST_SHOWN = 8;

    public function __invoke(Request $request): View
    {
        $request->validate([
            'region' => ['nullable', 'string', 'max:60'],
            'branch' => ['nullable', 'integer'],
            'institution' => ['nullable', 'integer'],
        ]);

        $period = ReportPeriod::fromRequest($request);
        $performance = new BranchPerformance($period->start, $period->end);

        // The platform owner sees every institution's branches until one is chosen.
        $platform = Tenant::currentId() === null;
        $all = Branch::with(['region', 'institution'])->orderBy('id')
            ->when($platform && $request->filled('institution'), fn ($query) => $query->where('institution_id', $request->integer('institution')))
            ->get();
        $branches = $all->when($request->filled('region'), fn ($list) => $list->filter(fn (Branch $branch) => $branch->region?->name === $request->region))->values();
        abort_if($request->filled('branch') && ! $branches->contains('id', $request->integer('branch')), 404);

        $rows = $performance->compare($branches);
        $ranked = $rows->whereNotNull('rank');
        $shown = $rows->count() > self::MOST_SHOWN ? $ranked->take(self::MOST_SHOWN) : $rows;
        $colors = $shown->sortBy('id')->values()->mapWithKeys(fn (array $row, int $index) => [$row['id'] => self::COLORS[$index]]);

        $view = [
            'performance' => $performance,
            'rows' => $rows,
            'ranked' => $ranked,
            'shown' => $shown->sortBy('id')->values(),
            'colors' => $colors,
            'branches' => $branches,
            'regions' => $all->pluck('region.name')->filter()->unique()->sort()->values(),
            'institutions' => $platform ? Institution::orderBy('name')->get(['id', 'name']) : collect(),
            'period' => $period,
            'trend' => $performance->trend(),
            'products' => $performance->products(),
            'officers' => $performance->officers(),
        ];

        if ($request->filled('branch')) {
            $id = $request->integer('branch');

            return view('reports.branches.show', $view + [
                'branch' => Branch::find($id),
                'row' => $rows->firstWhere('id', $id),
                'previousTrend' => $performance->trend(previous: true),
                'methods' => $performance->collectedByMethod($id),
                'income' => $performance->byAccount($id, 'Income'),
                'expenses' => $performance->byAccount($id, 'Expense'),
            ]);
        }

        return view('reports.branches.index', $view + [
            'unassigned' => $request->hasAny(['region', 'institution']) ? null : $performance->unassigned(),
            'regionRows' => $this->byRegion($rows),
        ]);
    }

    /** @return list<array<string, mixed>> The branches added up by region, unrecorded regions last. */
    private function byRegion(Collection $rows): array
    {
        return $rows->groupBy(fn (array $row) => $row['region'] ?? '')->map(function ($group, string $region): array {
            $sum = fn (string $figure) => $group->sum(fn (array $row) => $row['figures'][$figure]);

            return [
                'name' => $region ?: null,
                'branches' => $group->count(),
                'portfolio' => $sum('portfolio'),
                'disbursed' => $sum('disbursed'),
                'collected' => $sum('collected'),
                'net' => $sum('net'),
                'borrowers' => $sum('borrowers'),
                'par' => $sum('portfolio') > 0 ? round($sum('at_risk') / $sum('portfolio') * 100, 1) : null,
            ];
        })->sortBy([fn (array $a, array $b) => [$a['name'] === null, $b['portfolio']] <=> [$b['name'] === null, $a['portfolio']]])->values()->all();
    }
}
