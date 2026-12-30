<?php

namespace App\Http\Controllers;

use App\Models\LoanClassChange;
use App\Services\LoanClasses;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Which loans moved from one class of risk to another in a period, and how much money moved with them. */
class LoanClassReportController extends Controller
{
    public function __invoke(Request $request, LoanClasses $classes): View|StreamedResponse
    {
        $request->validate(['way' => ['nullable', 'in:worse,better'], 'view' => ['nullable', 'in:csv']]);
        Tenant::require();
        $institution = Tenant::institution();

        $asked = ReportPeriod::fromRequest($request);
        $today = CarbonImmutable::today();
        $period = new ReportPeriod($asked->start->min($today), $asked->end->min($today));
        $way = $request->input('way');
        $changes = LoanClassChange::with('loan.client')
            ->whereDate('changed_on', '>=', $period->start)->whereDate('changed_on', '<=', $period->end)
            ->when($way, fn (Builder $query) => $query->whereNotNull('from_class')->where('is_worse', $way === 'worse'));

        if ($request->input('view') === 'csv') {
            return $this->download($changes->orderBy('changed_on')->orderBy('id'), $period);
        }

        return view('reports.loan_classes', [
            'period' => $period, 'way' => $way, 'perClient' => $classes->perClient($institution->id),
            // The evening before the first day is where the period starts from.
            'moves' => $classes->moves($institution, $period->start->subDay()->toDateString(), $period->end->toDateString()),
            'changes' => $changes->latest('changed_on')->latest('id')->listing(),
        ]);
    }

    /** @param  Builder<LoanClassChange>  $changes */
    private function download(Builder $changes, ReportPeriod $period): StreamedResponse
    {
        return response()->streamDownload(function () use ($changes): void {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Date', 'Loan', 'Client', 'From', 'To', 'Days late', 'Principal owed', 'Why']);
            // A sheet must not take a name that begins with one of these signs for a formula.
            $safe = fn (?string $text): string => preg_match('/^[=+\-@\t\r]/', (string) $text) ? "'".$text : (string) $text;
            foreach ($changes->lazy() as $change) {
                fputcsv($file, [$change->changed_on->toDateString(), $change->loan?->loan_no, $safe($change->loan?->client?->full_name), $safe($change->from_class), $safe($change->to_class), $change->days_late, $change->principal, $change->reason]);
            }
            fclose($file);
        }, 'loan-classes-'.implode('-to-', $period->query()).'.csv', ['Content-Type' => 'text/csv']);
    }
}
