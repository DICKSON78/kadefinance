<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PayrollEmployee;
use App\Models\StaffBenefit;
use App\Services\Alerts;
use App\Services\Payroll;
use App\Services\StaffRequests;
use App\Support\MoneyPlaces;
use App\Support\PayRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What an employee earns and where it goes. Kept apart from the rest of the staff file, because these are what a dishonest person would change. */
class PayController extends Controller
{
    public function pay(Request $request, PayrollEmployee $employee, Payroll $payroll): RedirectResponse
    {
        $data = $request->validate([
            'basic_salary' => ['required', 'numeric', 'min:1'],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.($employee->joining_date ?? today()->subYears(5))->toDateString(), 'before_or_equal:'.today()->addYear()->toDateString()],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        StaffRequests::ensureMayTouchPayOf($request->user(), $employee);
        $arrears = $payroll->changePay($employee, (float) $data['basic_salary'], CarbonImmutable::parse($data['effective_from']), $data['reason'], $request->user()->id);
        $least = PayRules::minimumFor($employee, substr($data['effective_from'], 0, 7));

        return $this->back($employee)->with('success', "New salary of {$employee->full_name} saved."
            .($arrears > 0 ? ' TZS '.number_format($arrears).' for the months already approved is added to the next salary.' : '')
            .($least !== null && $data['basic_salary'] < $least ? ' It is below the lowest pay of TZS '.number_format($least).' fixed by law.' : ''));
    }

    public function place(Request $request, PayrollEmployee $employee, Alerts $alerts): RedirectResponse
    {
        $data = $request->validate(['pay_method' => ['required', Rule::in(array_keys(MoneyPlaces::METHODS))], ...self::placeRules((string) $request->input('pay_method'))]);
        StaffRequests::ensureMayTouchPayOf($request->user(), $employee);
        if (isset($data['phone_money_no'])) {
            $data['phone_money_no'] = MoneyPlaces::phone($data['phone_money_no']);
        }
        $employee->update($data);
        AuditLog::record('UPDATE', $employee, $employee->emp_no, 'Where the salary of '.$employee->full_name.' is paid'.AuditLog::changes($employee));
        // If somebody else did it, the owner of the salary is the first who should know.
        $alerts->payPlaceChanged($employee);

        return $this->back($employee)->with('success', "The salary of {$employee->full_name} is now paid to {$employee->payPlace()}.");
    }

    public function benefit(Request $request, PayrollEmployee $employee): RedirectResponse
    {
        $data = $request->validate(StaffBenefit::rules($request->input('kind')), [], [
            'details.market_rent' => 'market rent', 'details.employer_cost' => 'cost to the employer', 'details.rent_paid' => 'rent paid by the employee', 'details.engine' => 'engine size', 'details.made_in' => 'year made',
            'details.balance' => 'balance', 'details.rate' => 'rate', 'details.months' => 'months', 'details.value' => 'value',
        ]);
        StaffRequests::ensureMayTouchPayOf($request->user(), $employee);
        $benefit = $employee->benefits()->create([...$data, 'details' => $data['details'] ?? [], 'institution_id' => $employee->institution_id, 'created_by' => $request->user()->id]);
        AuditLog::record('CREATE', $benefit, $employee->emp_no, "{$benefit->label()} given to {$employee->full_name} from {$benefit->first_month}");

        return $this->back($employee)->with('success', 'Saved. Its tax is counted from the salary of '.$benefit->first_month.'.');
    }

    /**
     * @param  ?string  $method  How the salary is paid, when it has to be complete.
     * @return array<string, list<mixed>>
     */
    public static function placeRules(?string $method): array
    {
        $need = fn (string $for): string => $method === $for ? 'required' : 'nullable';

        return [
            'bank_name' => [$need('Bank'), 'string', 'max:120'],
            'bank_branch' => ['nullable', 'string', 'max:120'],
            'bank_account_no' => [$need('Bank'), 'string', 'max:60', 'regex:/^(?=.*\d)[A-Za-z0-9 \-\/]{5,40}$/'],
            'phone_network' => [$need('Mobile_Money'), Rule::in(array_keys(MoneyPlaces::networks()))],
            'phone_money_no' => [$need('Mobile_Money'), 'string', 'max:40', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! MoneyPlaces::phone((string) $value)) {
                    $fail('Write the phone number in full, for example 0754 123 456.');
                }
            }],
        ];
    }

    private function back(PayrollEmployee $employee): RedirectResponse
    {
        return redirect()->to(route('hr.staff.show', $employee).'#pay');
    }
}
