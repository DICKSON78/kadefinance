<?php

namespace App\Http\Controllers\Insurance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Insurance\Claim;
use App\Models\Insurance\ClaimMovement;
use App\Models\Insurance\Intermediary;
use App\Models\Insurance\Policy;
use App\Models\Insurance\Transaction;
use App\Services\Insurance\Performance;
use App\Services\Insurance\Premiums;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OverviewController extends Controller
{
    public function index(Premiums $premiums, Performance $performance): View
    {
        $today = CarbonImmutable::today();
        $months = collect(range(5, 0))->map(fn (int $back) => $today->startOfMonth()->subMonths($back));
        $perMonth = fn ($rows, string $column) => $months->mapWithKeys(fn (CarbonImmutable $month) => [
            $month->format('M') => round((float) $rows->filter(fn ($row) => $row->{$column}->isSameMonth($month))->sum(fn ($row) => $row instanceof Transaction ? $row->premium : $row->amount), 2),
        ]);
        $written = Transaction::whereDate('booked_on', '>=', $months->first())->get(['id', 'booked_on', 'premium']);
        $paid = ClaimMovement::where('type', 'Payment')->whereDate('moved_on', '>=', $months->first())->get(['id', 'moved_on', 'amount']);
        $claims = Claim::open()->with('movements', 'policy:id,policy_no,customer_id', 'policy.customer:id,name')->get();
        $debtors = $premiums->debtors();

        return view('insurer.index', [
            'written' => $perMonth($written, 'booked_on'),
            'paid' => $perMonth($paid, 'moved_on'),
            'inForce' => Policy::inForce()->count(),
            'sumInsured' => (float) Policy::inForce()->sum('sum_insured'),
            'claims' => $claims,
            'late' => $claims->filter->isLate(),
            'toDecide' => $claims->filter(fn (Claim $claim) => $claim->nextStep()['key'] === 'decided_on')->count(),
            'owed' => $debtors->sum('owed'),
            'overdue' => $debtors->sum('overdue'),
            'overdueCount' => $debtors->where('overdue', '>', 0)->count(),
            'quotes' => Policy::whereIn('status', ['Quotation', 'Approved'])->count(),
            'referred' => Policy::where('status', 'Referred')->count(),
            'renewals' => $this->renewals()->count(),
            'licences' => Intermediary::where('is_active', true)->whereDate('licence_expires_on', '<=', $today->addDays(60))->count(),
            'year' => $performance->totals(new ReportPeriod($today->startOfYear(), $today)),
            'institution' => Tenant::institution(),
        ]);
    }

    /** The licence and contacts printed on quotations, policies and receipts. */
    public function company(Request $request): RedirectResponse
    {
        $institution = Tenant::institution();
        $institution->update($request->validate([
            'bot_license_no' => ['nullable', 'string', 'max:255'], 'tin_no' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:255'], 'address' => ['nullable', 'string', 'max:255'],
        ]) + ['onboarding_complete' => $request->filled('bot_license_no') && $request->filled('tin_no')]);
        AuditLog::record('UPDATE', $institution, $institution->code, 'Company details changed');

        return back()->with('success', 'Company details saved.');
    }

    private function renewals(): Builder
    {
        return Policy::where('status', 'Active')->whereDate('ends_on', '>=', today()->subDays(30))->whereDate('ends_on', '<=', today()->addDays(60))->whereDoesntHave('renewal');
    }
}
