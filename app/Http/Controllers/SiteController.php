<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Support\AppRegistry;
use Illuminate\Support\Arr;
use Illuminate\View\View;

/** The public website. */
class SiteController extends Controller
{
    /** Who works with us, and the apps they open every day. The rest can still be switched on. */
    private const KINDS = [
        'company' => ['name' => 'Microfinance company', 'text' => 'You lend your own money. Loans, late payments and the regulator are your day.', 'apps' => ['mfi', 'outreach', 'insurance', 'accounting', 'hr', 'payroll', 'compliance', 'reports', 'credit']],
        'saccos' => ['name' => 'SACCOS', 'text' => 'Members save, hold shares and borrow. One member, one record, whatever they do.', 'apps' => ['mfi', 'savings', 'outreach', 'accounting', 'hr', 'payroll', 'compliance', 'reports', 'credit']],
        'vicoba' => ['name' => 'VICOBA', 'text' => 'The group meets, buys shares, lends to its members and shares out at the end of the cycle.', 'apps' => ['vicoba', 'savings', 'accounting', 'reports']],
        'insurer' => ['name' => 'Insurance company', 'text' => 'From the quotation to the claim, with premium, reinsurance and commission in the same books.', 'apps' => ['insurer', 'accounting', 'hr', 'payroll', 'reports']],
    ];

    public function home(): View
    {
        return view('landing', [
            'apps' => Arr::except(AppRegistry::forInstitutions(), 'admin'),
            'kinds' => self::KINDS,
            'plans' => Plan::where('is_active', true)->whereNull('institution_id')->where('monthly_price', '>', 0)->orderBy('monthly_price')->get(),
            'trialDays' => (int) config('saas.trial_days'),
        ]);
    }
}
