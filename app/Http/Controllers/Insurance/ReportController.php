<?php

namespace App\Http\Controllers\Insurance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Insurance\Closing;
use App\Models\Insurance\Transaction;
use App\Services\Insurance\Closings;
use App\Services\Insurance\Performance;
use App\Support\Csv;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function performance(Request $request, Performance $performance): View
    {
        $period = ReportPeriod::fromRequest($request, 'year');
        $split = array_key_exists((string) $request->query('by'), Performance::SPLITS) ? $request->query('by') : 'class';
        $rows = $performance->by($split, $period);

        return view('insurer.reports.performance', ['period' => $period, 'split' => $split, 'rows' => $rows, 'totals' => $performance->totals($period, $rows)]);
    }

    public function premium(Request $request): View|StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);
        $query = Transaction::whereDate('booked_on', '>=', $period->start)->whereDate('booked_on', '<=', $period->end)->with('policy.customer', 'policy.product', 'policy.intermediary');

        if ($request->query('export') === 'csv') {
            return Csv::download("premium-register-{$period->start->format('Ymd')}-{$period->end->format('Ymd')}.csv", [
                ['Date', 'Note', 'Type', 'Policy', 'Insured', 'Class', 'Agent or broker', 'Cover from', 'Cover to', 'Sum insured change', 'Premium', 'VAT', 'Levy', 'Stamp duty', 'Total', 'Commission'],
                ...$query->orderBy('id')->get()->map(fn (Transaction $row) => [
                    $row->booked_on->toDateString(), $row->note_no, $row->type, $row->policy->policy_no, $row->policy->customer->name, $row->policy->product->getAttribute('class'), $row->policy->intermediary?->name ?? 'Direct',
                    $row->effective_from->toDateString(), $row->effective_to->toDateString(), $row->sum_insured_change, $row->premium, $row->vat, $row->levy, $row->stamp_duty, $row->total, $row->commission,
                ]),
            ]);
        }

        return view('insurer.reports.premium', [
            'period' => $period,
            'totals' => (clone $query)->toBase()->selectRaw('COUNT(*) as number, SUM(premium) as premium, SUM(vat) as vat, SUM(levy + stamp_duty) as levy, SUM(total) as total, SUM(commission) as commission')->first(),
            'rows' => $query->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function closings(Closings $closings): View
    {
        $rows = Closing::orderByDesc('closed_to')->paginate(24);
        $last = Closing::orderByDesc('closed_to')->first();

        return view('insurer.reports.closings', [
            'closings' => $rows, 'last' => $last, 'now' => $closings->levels((int) Tenant::currentId(), CarbonImmutable::today()),
            'next' => $last ? CarbonImmutable::parse($last->closed_to)->addDay() : CarbonImmutable::today()->subMonthNoOverflow()->startOfMonth(),
        ]);
    }

    public function close(Request $request, Closings $closings): RedirectResponse
    {
        // A month is closed when it is over.
        $data = $request->validate(['month' => ['required', 'date_format:Y-m', 'before_or_equal:'.today()->addDay()->subMonthNoOverflow()->format('Y-m')]]);
        $closing = $closings->close(CarbonImmutable::createFromFormat('!Y-m', $data['month']));
        AuditLog::record('CLOSE', $closing, $data['month'], 'Insurance reserves closed for '.$closing->closed_to->format('F Y'));

        return back()->with('success', 'Reserves for '.$closing->closed_to->format('F Y').' are posted to the accounts.');
    }
}
