<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\InstitutionSetting;
use App\Services\CashAhead;
use App\Support\Csv;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What should come in and go out in the months ahead, and what did in the months behind. */
class CashAheadController extends Controller
{
    public function index(Request $request, CashAhead $ahead): View|StreamedResponse
    {
        $request->validate(['branch' => ['nullable', Tenant::exists('branches')]]);
        $branch = $request->integer('branch') ?: null;
        if ($request->query('export') === 'csv') {
            return Csv::download('money-to-come-by-loan-'.today()->toDateString().'.csv', $ahead->byLoan($branch));
        }
        $institution = (int) Tenant::currentId();

        return view('reports.cash_ahead', [
            'ahead' => $ahead->look($institution, $branch),
            'past' => $ahead->past(12, $branch),
            'names' => CashAhead::NAMES,
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'branch' => $branch,
            'stays' => (float) InstitutionSetting::getValue($institution, CashAhead::SETTING, 0),
        ]);
    }

    public function stays(Request $request): RedirectResponse
    {
        $data = $request->validate(['stays' => ['required', 'numeric', 'between:0,100']]);
        InstitutionSetting::setValue((int) Tenant::currentId(), CashAhead::SETTING, (string) $data['stays']);

        return back()->with('success', 'Saved.');
    }
}
