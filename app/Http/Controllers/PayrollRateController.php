<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\PayeBand;
use App\Models\PayheadRate;
use App\Models\PayrollPayhead;
use App\Models\PayrollSalary;
use App\Services\Payroll;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The tax steps and the percentages of the law, each from the month it begins, so that an older month keeps its own. */
class PayrollRateController extends Controller
{
    public function __construct(private readonly Payroll $payroll) {}

    public function index(): View
    {
        $bands = PayeBand::orderBy('band_from')->get();
        $now = today()->format('Y-m');

        return view('payroll.rates', [
            'now' => PayeBand::inMonth($bands, $now),
            'sets' => $bands->groupBy(fn (PayeBand $band) => (string) $band->starts_on?->toDateString())->sortKeysDesc(),
            'payheads' => PayrollPayhead::where('category', 'like', 'stat-%')->where('is_percentage', true)->with('rates')->orderBy('name')->get(),
            'month' => $now,
        ]);
    }

    /** The steps are given by where each begins; the next one is where it ends. */
    public function bands(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'starts' => ['required', 'date_format:Y-m'],
            'from' => ['required', 'array', 'min:1', 'max:12'], 'from.*' => ['nullable', 'numeric', 'min:0'],
            'rate' => ['required', 'array'], 'rate.*' => ['nullable', 'numeric', 'between:0,100'],
        ], [], ['starts' => 'first month', 'from.*' => 'start of the step', 'rate.*' => 'rate']);
        $steps = collect($data['from'])->map(fn ($from, int|string $at) => [$from, $data['rate'][$at] ?? null])->reject(fn (array $step) => $step[0] === null && $step[1] === null)->values();
        $problem = match (true) {
            $steps->contains(fn (array $step) => $step[0] === null || $step[1] === null) => 'Every step needs both where it begins and its rate.',
            $steps->isEmpty() || (float) $steps[0][0] !== 0.0 => 'The first step begins at 0.',
            $steps->pluck(0)->map(fn ($from) => (float) $from)->sliding(2)->contains(fn ($pair) => $pair->last() <= $pair->first()) => 'Each step must begin above the one before it.',
            default => null,
        };
        if ($problem !== null) {
            throw ValidationException::withMessages(['from' => $problem]);
        }

        DB::transaction(function () use ($steps, $data): void {
            $day = CarbonImmutable::parse($data['starts'].'-01');
            PayeBand::whereDate('starts_on', $day)->get()->each->delete();
            foreach ($steps as $at => [$from, $rate]) {
                $to = $steps[$at + 1][0] ?? null;
                PayeBand::create(['institution_id' => Tenant::require(), 'band_from' => $from, 'band_to' => $to, 'rate_pct' => $rate, 'starts_on' => $day,
                    'description' => $to ? 'TZS '.number_format((float) $from).' – '.number_format((float) $to)." at {$rate}%" : 'Over TZS '.number_format((float) $from)." at {$rate}%"]);
            }
            AuditLog::record('UPDATE', Tenant::institution(), $data['starts'], 'PAYE steps from '.$data['starts'].': '.$steps->map(fn (array $step) => number_format((float) $step[0]).' at '.(float) $step[1].'%')->implode(', '));
            $this->payroll->refreshDrafts();
        });

        return back()->with('success', 'The tax from '.$data['starts'].' is saved. Earlier months keep theirs.'.$this->approvedSince($data['starts']));
    }

    public function rate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'payhead_id' => ['required', Rule::in(PayrollPayhead::where('category', 'like', 'stat-%')->where('is_percentage', true)->pluck('id'))],
            'percent' => ['required', 'numeric', 'between:0,100'], 'starts' => ['required', 'date_format:Y-m'],
        ], [], ['payhead_id' => 'contribution', 'starts' => 'first month']);
        $payhead = PayrollPayhead::findOrFail($data['payhead_id']);

        DB::transaction(function () use ($payhead, $data, $request): void {
            $day = CarbonImmutable::parse($data['starts'].'-01');
            $rate = PayheadRate::where('payhead_id', $payhead->id)->whereDate('starts_on', $day)->first() ?? new PayheadRate(['institution_id' => Tenant::require(), 'payhead_id' => $payhead->id, 'starts_on' => $day]);
            $rate->fill(['percentage_value' => $data['percent'], 'created_by' => $request->user()->id])->save();
            AuditLog::record('UPDATE', $payhead, $payhead->code, "{$payhead->name} is ".(float) $data['percent']."% from {$data['starts']}");
            $this->payroll->refreshDrafts();
        });

        return back()->with('success', "{$payhead->name} is ".(float) $data['percent'].'% from '.$data['starts'].'.'.$this->approvedSince($data['starts']));
    }

    /** What begins in a month that has approved salaries stays, or their tax could not be explained any more. */
    public function destroy(Request $request, string $kind, string $key): RedirectResponse
    {
        DB::transaction(function () use ($kind, $key): void {
            $rates = $kind === 'bands' ? PayeBand::whereDate('starts_on', $key)->get() : PayheadRate::whereKey($key)->get();
            abort_if($rates->isEmpty(), 404);
            $month = $rates->first()->starts_on->format('Y-m');
            if (PayrollSalary::whereIn('status', ['Approved', 'Paid'])->where('payroll_month', '>=', $month)->exists()) {
                throw new \DomainException("Salaries from {$month} on are approved with it already. Write a new one from a later month.");
            }
            AuditLog::record('DELETE', Tenant::institution(), $month, ($kind === 'bands' ? 'PAYE steps' : $rates->first()->payhead->name.', '.$rates->first()->percentage_value.'%').' from '.$month);
            $rates->each->delete();
            $this->payroll->refreshDrafts();
        });

        return back()->with('success', 'Removed. Draft salaries are worked out again.');
    }

    private function approvedSince(string $month): string
    {
        $count = PayrollSalary::whereIn('status', ['Approved', 'Paid'])->where('payroll_month', '>=', $month)->count();

        return $count > 0 ? " {$count} salaries of {$month} or later are approved already and do not change." : '';
    }
}
