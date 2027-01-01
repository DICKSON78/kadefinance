<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private const OFFICER = ['meetings.use', 'files.use', 'letters.write', 'crm.use', 'loans.follow_up', 'clients.manage', 'clients.move', 'loans.apply', 'loans.approve', 'savings.view', 'vicoba.manage', 'credit.manage', 'insurance.view'];

    private const CASHIER = ['meetings.use', 'files.use', 'till.use', 'loans.disburse', 'loans.repay', 'savings.view', 'savings.transact', 'ins.view', 'ins.cash'];

    private const ACCOUNTANT = ['meetings.use', 'files.use', 'letters.write', 'securities.manage', 'originators.pay', 'approvals.decide', 'till.review', 'vendors.manage', 'loans.reverse', 'savings.reverse', 'savings.interest', 'accounting.manage', 'payroll.manage', 'hr.manage', 'reports.branches', 'reports.cash_ahead', 'reports.build', 'compliance.manage', 'insurance.view', 'insurance.manage', 'ins.view', 'ins.cash', 'ins.books'];

    /** @return array<string, array{string, list<string>}> */
    public static function limitedRoles(): array
    {
        return [
            'loan officer' => ['Loan Officer', self::OFFICER],
            'cashier' => ['Cashier', self::CASHIER],
            'accountant' => ['Accountant', self::ACCOUNTANT],
        ];
    }

    #[DataProvider('limitedRoles')]
    public function test_role_has_only_its_own_abilities(string $role, array $expected): void
    {
        $user = $this->createStaff($this->createInstitution(), $role);

        $allowed = array_filter(array_keys(config('permissions')), fn (string $ability) => Gate::forUser($user)->allows($ability));

        $this->assertEqualsCanonicalizing($expected, array_values($allowed));
    }

    public function test_director_has_every_ability_except_running_the_platform(): void
    {
        $user = $this->createStaff($this->createInstitution(), 'Director');

        $denied = array_filter(array_keys(config('permissions')), fn (string $ability) => Gate::forUser($user)->denies($ability));

        $this->assertSame(['platform.manage'], array_values($denied));
    }

    /** @return array<string, array{string, string, string}> */
    public static function forbiddenRequests(): array
    {
        return [
            'cashier approves a loan' => ['Cashier', 'post', '/loans/{loan}/approve'],
            'cashier rejects a loan' => ['Cashier', 'post', '/loans/{loan}/reject'],
            'officer disburses' => ['Loan Officer', 'post', '/loans/{loan}/disburse'],
            'officer records a repayment' => ['Loan Officer', 'post', '/loans/{loan}/repay'],
            'officer restructures' => ['Loan Officer', 'post', '/loans/{loan}/restructures'],
            'officer writes off' => ['Loan Officer', 'post', '/loans/{loan}/write-off'],
            'accountant writes off' => ['Accountant', 'post', '/loans/{loan}/write-off'],
            'accountant sees savings' => ['Accountant', 'get', '/savings'],
            'cashier sees accounts' => ['Cashier', 'get', '/accounting/coa'],
            'officer lists users' => ['Loan Officer', 'get', '/users'],
            'cashier changes settings' => ['Cashier', 'post', '/settings'],
            'director lists institutions' => ['Director', 'get', '/saas/institutions'],
        ];
    }

    #[DataProvider('forbiddenRequests')]
    public function test_request_outside_the_role_is_refused(string $role, string $method, string $uri): void
    {
        $institution = $this->createInstitution();
        $loan = $this->createLoan($institution);

        $this->actingAs($this->createStaff($institution, $role))
            ->{$method}(str_replace('{loan}', (string) $loan->id, $uri))
            ->assertForbidden();

        $this->assertSame('Pending', $loan->fresh()->status);
    }

    public function test_loan_officer_cannot_decide_their_own_application(): void
    {
        $institution = $this->createInstitution();
        $officer = $this->createStaff($institution, 'Loan Officer');
        $loan = $this->createLoan($institution, ['created_by' => $officer->id]);

        $this->actingAs($officer)->post(route('loans.approve', $loan))->assertForbidden();
        $this->actingAs($officer)->post(route('loans.reject', $loan))->assertForbidden();

        $this->assertSame('Pending', $loan->fresh()->status);
    }

    public function test_loan_officer_approves_an_application_prepared_by_a_colleague(): void
    {
        $institution = $this->createInstitution();
        $colleague = $this->createStaff($institution, 'Loan Officer');
        $loan = $this->createLoan($institution, ['created_by' => $colleague->id]);

        $this->actingAs($this->createStaff($institution, 'Loan Officer'))
            ->post(route('loans.approve', $loan))->assertRedirect();

        $this->assertSame('Approved', $loan->fresh()->status);
    }

    public function test_director_approves_an_application_they_prepared(): void
    {
        $institution = $this->createInstitution();
        $director = $this->createStaff($institution, 'Director');
        $loan = $this->createLoan($institution, ['created_by' => $director->id]);

        $this->actingAs($director)->post(route('loans.approve', $loan))->assertRedirect();

        $this->assertSame('Approved', $loan->fresh()->status);
    }

    /** @return array<string, array{string, list<string>, list<string>}> */
    public static function loanPageActions(): array
    {
        return [
            'cashier' => ['Cashier', ['loans.repay'], ['loans.writeoff', 'loans.restructures']],
            'loan officer' => ['Loan Officer', [], ['loans.repay', 'loans.writeoff', 'loans.restructures']],
            'director' => ['Director', ['loans.repay', 'loans.writeoff', 'loans.restructures'], []],
        ];
    }

    #[DataProvider('loanPageActions')]
    public function test_loan_page_offers_only_permitted_actions(string $role, array $shown, array $hidden): void
    {
        $institution = $this->createInstitution();
        $loan = $this->createDisbursedLoan($institution);

        $response = $this->actingAs($this->createStaff($institution, $role))->get(route('loans.show', $loan))->assertOk();

        foreach ($shown as $route) {
            $response->assertSee(route($route, $loan));
        }
        foreach ($hidden as $route) {
            $response->assertDontSee(route($route, $loan));
        }
    }

    /** @return array<string, array{string, list<string>}> */
    public static function readablePages(): array
    {
        $common = ['/dashboard', '/clients', '/clients/groups', '/clients/guarantors', '/centers', '/loans', '/loans/applications', '/loans/disbursements', '/loans/repayments', '/loans/products', '/loans/calculator', '/loans/collaterals'];

        return [
            'loan officer' => ['Loan Officer', [...$common, '/loans/create', '/clients/create', '/savings', '/savings/dashboard']],
            'cashier' => ['Cashier', [...$common, '/savings', '/savings/dashboard', '/savings/products', '/savings/fixed-deposits', '/savings/recurring-deposits', '/savings/accounts/create']],
            'accountant' => ['Accountant', [...$common, '/savings/post-interest', '/savings/interest-history']],
            'director' => ['Director', [...$common, '/savings/dashboard', '/users', '/users/create', '/settings', '/billing', '/apps']],
        ];
    }

    #[DataProvider('readablePages')]
    public function test_role_opens_its_pages(string $role, array $pages): void
    {
        // The savings dashboard groups by month with a MySQL function that SQLite lacks.
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('DATE_FORMAT', fn (string $date) => substr($date, 0, 7));
        }
        $this->actingAs($this->createStaff($this->createInstitution(), $role));

        foreach ($pages as $page) {
            $status = $this->get($page)->getStatusCode();
            $this->assertSame(200, $status, "{$role} GET {$page}");
        }
    }

    public function test_rejecting_a_disbursed_loan_is_refused(): void
    {
        $institution = $this->createInstitution();
        $loan = $this->createDisbursedLoan($institution);

        $this->actingAs($this->createStaff($institution, 'Director'))->post(route('loans.reject', $loan))->assertForbidden();

        $this->assertSame('Disbursed', $loan->fresh()->status);
    }
}
