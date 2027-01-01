<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\PayrollEmployee;
use App\Models\PayrollSalary;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A bank or a landlord holds a payslip and wants to know whether it is true. Only who has the long number of the paper sees its figures. */
class PayslipCheckController extends Controller
{
    public function __invoke(Request $request, ?string $code = null): View
    {
        $code = preg_replace('/\D/', '', (string) ($code ?? $request->query('code')));
        $salary = strlen($code) === 16 ? PayrollSalary::withoutGlobalScopes()->where('slip_code', $code)->whereIn('status', ['Approved', 'Paid'])->first() : null;

        return view('payroll.check', [
            'code' => $code, 'salary' => $salary,
            'employee' => $salary ? PayrollEmployee::withoutGlobalScopes()->find($salary->employee_id) : null,
            'office' => $salary ? Institution::withoutGlobalScopes()->find($salary->institution_id)?->name : null,
        ]);
    }
}
