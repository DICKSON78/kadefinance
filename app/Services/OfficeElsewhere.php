<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Collateral;
use App\Models\Document;
use App\Models\Expense;
use App\Models\Guarantor;
use App\Models\Insurance;
use App\Models\JobApplicant;
use App\Models\Loan;
use App\Models\PayrollEmployee;
use App\Models\SavingsAccount;
use App\Models\StaffClaim;
use App\Models\SupplierBill;
use App\Models\User;
use App\Models\Vendor;
use App\Support\AppRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Papers that the other apps keep: contracts in the files of staff, agreements of loans, receipts of suppliers.
 * They stay where they are; here they are found in one place, by those who may open them there.
 */
class OfficeElsewhere
{
    /** Key => name, icon, app, ability (or none), and whose papers they are. */
    private const PLACES = [
        'staff' => ['Staff', 'ph-identification-badge', 'hr', 'hr.manage', [PayrollEmployee::class, StaffClaim::class, JobApplicant::class]],
        'loans' => ['Loans', 'ph-bank', 'mfi', null, [Loan::class, Collateral::class]],
        'clients' => ['Clients', 'ph-users', 'mfi', null, [Client::class, Guarantor::class]],
        'savings' => ['Savings', 'ph-piggy-bank', 'savings', 'savings.view', [SavingsAccount::class]],
        'suppliers' => ['Suppliers and costs', 'ph-storefront', 'accounting', 'accounting.manage', [Vendor::class, SupplierBill::class, Expense::class]],
        'insurance' => ['Insurance', 'ph-shield-check', 'insurer', 'ins.view', [Insurance\Customer::class, Insurance\Policy::class, Insurance\Claim::class]],
    ];

    /** @return array<string, array{0: string, 1: string}> Places this person may look in: key => name and icon. */
    public function places(User $user): array
    {
        $apps = AppRegistry::visibleTo($user);

        return collect(self::PLACES)->filter(fn (array $place) => isset($apps[$place[2]]) && ($place[3] === null || $user->can($place[3])))->map(fn (array $place) => [$place[0], $place[1]])->all();
    }

    /** @return Builder<Document> A record of another branch stays hidden, as on its own pages. */
    public function papers(string $place): Builder
    {
        return Document::query()->whereHasMorph('documentable', self::PLACES[$place][4]);
    }

    /** @return array{0: string, 1: ?string} Whose paper it is, and the page of it. */
    public static function whose(Document $paper): array
    {
        $of = $paper->documentable;
        $link = fn (string $route, mixed $to = null): string => route($route, $to ?? $of);

        return match (true) {
            $of instanceof Loan => [$of->loan_no.', '.$of->client?->full_name, $link('loans.show')],
            $of instanceof Client => [$of->full_name, $link('clients.show')],
            $of instanceof PayrollEmployee => [$of->full_name, $link('hr.staff.show')],
            $of instanceof StaffClaim => [(string) $of->employee?->full_name, $of->employee_id ? $link('hr.staff.show', $of->employee_id) : null],
            $of instanceof SavingsAccount => [$of->account_no.', '.$of->client?->full_name, $link('savings.show')],
            $of instanceof Vendor => [$of->name, $link('accounting.suppliers.show')],
            $of instanceof SupplierBill => [(string) $of->supplier, $link('accounting.bills.show')],
            $of instanceof Expense => [(string) $of->description, $link('accounting.expenses.show')],
            $of instanceof Insurance\Customer => [$of->name, $link('ins.customers.show')],
            $of instanceof Insurance\Policy => [(string) $of->policy_no, $link('ins.policies.show')],
            $of instanceof Insurance\Claim => [(string) $of->claim_no, $link('ins.claims.show')],
            $of instanceof Model => [(string) ($of->full_name ?: $of->name ?: $of->description), null],
            default => ['Deleted', null],
        };
    }
}
