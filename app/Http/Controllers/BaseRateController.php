<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BaseRate;
use App\Models\BaseRateValue;
use App\Models\Loan;
use App\Services\BaseRates;
use App\Support\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Rates that loans follow, and the days on which they change. */
class BaseRateController extends Controller
{
    public function index(): View
    {
        return view('loans.base_rates', [
            'rates' => BaseRate::with('values')->orderBy('name')->get(),
            'loans' => Loan::whereNotNull('base_rate_id')->whereIn('status', ['Disbursed', 'Active'])->toBase()->groupBy('base_rate_id')->selectRaw('base_rate_id, COUNT(*) as loans')->pluck('loans', 'base_rate_id'),
        ]);
    }

    public function store(Request $request, BaseRates $follow): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('base_rates')->where('institution_id', Tenant::currentId())],
            'rate' => ['required', 'numeric', 'between:0,100'],
        ]);
        DB::transaction(function () use ($data, $request): void {
            $rate = BaseRate::create(['institution_id' => Tenant::currentId(), 'name' => $data['name'], 'created_by' => $request->user()->id]);
            $rate->values()->create(['starts_on' => today()->toDateString(), 'rate' => $data['rate'], 'created_by' => $request->user()->id]);
            AuditLog::record('CREATE', $rate, $rate->name, 'Base rate of '.(float) $data['rate'].'% a year');
        });
        $follow->refreshProducts(today());

        return back()->with('success', 'The base rate was added. Choose it on a loan product.');
    }

    /** Running loans get the new rate in the night that the day begins. Interest before it stays as it was. */
    public function change(Request $request, BaseRate $rate): RedirectResponse
    {
        $data = $request->validateWithBag('change', [
            'starts_on' => ['required', 'date_format:Y-m-d', 'after:today', Rule::unique('base_rate_values')->where('base_rate_id', $rate->id)],
            'rate' => ['required', 'numeric', 'between:0,100'],
        ], ['starts_on.after' => 'A rate changes from tomorrow at the earliest.']);
        $rate->values()->create([...$data, 'created_by' => $request->user()->id]);
        AuditLog::record('UPDATE', $rate, $rate->name, 'Will be '.(float) $data['rate'].'% from '.$data['starts_on']);

        return back()->with('success', $rate->name.' will be '.(float) $data['rate'].'% from '.date('d M Y', strtotime($data['starts_on'])).'.');
    }

    public function forget(BaseRate $rate, BaseRateValue $value): RedirectResponse
    {
        abort_unless($value->base_rate_id === $rate->id, 404);
        if ($value->starts_on->lte(today())) {
            return back()->withErrors(['general' => 'This rate already counts. Set a new one from another day.']);
        }
        $value->delete();
        AuditLog::record('UPDATE', $rate, $rate->name, 'The change on '.$value->starts_on->format('d M Y').' was taken away');

        return back()->with('success', 'The change was taken away.');
    }
}
