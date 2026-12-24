<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Services\GenderEngagement;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Women and men compared: who takes part, who is lent to and who pays back. */
class GenderEngagementController extends Controller
{
    public function __invoke(Request $request): View
    {
        $request->validate(['branch' => ['nullable', 'integer']]);

        $branches = Branch::orderBy('name')->get(['id', 'name']);
        $branchId = $request->filled('branch') ? $request->integer('branch') : null;
        abort_if($branchId !== null && ! $branches->contains('id', $branchId), 404);

        $period = ReportPeriod::fromRequest($request);
        $engagement = new GenderEngagement($period, $branchId);

        return view('reports.gender', [
            'period' => $period,
            'branches' => $branches,
            'branch' => $branches->firstWhere('id', $branchId),
            'figures' => $engagement->compare(),
            'activities' => $engagement->activities(),
            'trend' => $engagement->trend(),
            'ages' => $engagement->ages(),
            'byBranch' => $branchId === null ? $engagement->branches() : collect(),
            'products' => $engagement->products(),
            'groupLoans' => $engagement->groupLoans(),
        ]);
    }
}
