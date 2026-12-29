<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\InstitutionSetting;
use App\Services\InterestEarned;
use App\Support\Csv;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Interest the loans have earned and nobody has paid yet. */
class InterestEarnedController extends Controller
{
    public function index(Request $request, InterestEarned $interest): View|StreamedResponse
    {
        $institution = Tenant::institution();
        abort_unless($institution !== null, 404);
        $rows = $interest->loans($institution->id)->sortByDesc(fn (array $row) => $row['due'] + $row['suspended'])->values();

        if ($request->boolean('csv')) {
            return Csv::download('interest-earned-'.today()->toDateString().'.csv', collect([['Loan', 'Borrower', 'Days late', 'Earned, not received', 'In suspense', 'Received in advance']])
                ->concat($rows->map(fn (array $row) => [$row['loan']->loan_no, $row['loan']->client?->full_name, $row['loan']->days_overdue, $row['due'], $row['suspended'], $row['advance']])));
        }

        return view('accounting.interest', ['rows' => $rows, 'on' => InterestEarned::isOn($institution->id)]);
    }

    public function save(Request $request, InterestEarned $interest): RedirectResponse
    {
        $institution = Tenant::institution();
        abort_unless($institution !== null, 404);
        $way = $request->validate(['way' => ['required', 'in:earned,paid']])['way'];

        $change = DB::transaction(function () use ($institution, $way, $interest, $request): float {
            InstitutionSetting::setValue($institution->id, InterestEarned::SETTING, $way);
            AuditLog::record('UPDATE', $institution, null, 'Interest is counted as income when it is '.$way);

            return $interest->post($institution->id, CarbonImmutable::today(), $request->user()->id);
        });

        return back()->with('success', 'Interest is counted when it is '.$way.'. Income changed by TZS '.number_format($change).' today.');
    }
}
