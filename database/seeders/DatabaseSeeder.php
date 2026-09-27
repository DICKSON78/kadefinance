<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Center;
use App\Models\Client;
use App\Models\Coa;
use App\Models\District;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\Region;
use App\Models\RepaymentSchedule;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RegionsDistrictsSectorsSeeder::class,
            RegistrationOptionSeeder::class,
            BotMsp2Seeder::class,
        ]);

        // ============ INSTITUTION ============
        $inst = Institution::create([
            'name' => 'KADE Finance Ltd',
            'code' => 'KDL',
            'phone' => '+255 22 211 0000',
            'email' => 'info@kadefinance.co.tz',
            'address' => 'Sokoine Drive, DSM',
            'is_active' => true,
        ]);

        $branches = collect(['Head Office DSM', 'Mwanza Branch', 'Arusha Branch', 'Mbeya Branch']);
        $branchModels = $branches->map(fn ($name) => Branch::create([
            'name' => $name,
            'code' => strtoupper(substr($name, 0, 3)),
            'institution_id' => $inst->id,
            'is_active' => true,
        ]));

        $defaultBranch = $branchModels->first();

        // ============ ROLES ============
        $roles = [
            'Super Admin'  => ['code' => 'super_admin',  'perms' => ['all']],
            'Director'     => ['code' => 'director',     'perms' => ['all']],
            'Loan Officer' => ['code' => 'loan_officer', 'perms' => ['loans', 'clients']],
            'Cashier'      => ['code' => 'cashier',      'perms' => ['collections']],
            'Accountant'   => ['code' => 'accountant',   'perms' => ['accounting']],
        ];

        $roleModels = [];
        foreach ($roles as $name => $r) {
            $role = Role::create([
                'name' => $name,
                'code' => $r['code'],
                'is_system' => true,
                'is_active' => true,
            ]);
            $roleModels[$name] = $role;

            foreach ($r['perms'] as $perm) {
                RolePermission::create([
                    'role_id' => $role->id,
                    'module' => $name === 'Super Admin' ? 'system' : $perm,
                    'permission' => $perm,
                ]);
            }
        }

        $superAdminRole = $roleModels['Super Admin'];
        $directorRole = $roleModels['Director'];
        $loanOfficerRole = $roleModels['Loan Officer'];
        $cashierRole = $roleModels['Cashier'];

        // ============ USERS ============
        // The platform owner (Super Admin) sits above every institution and is not
        // attached to any single tenant; institution staff are scoped to $inst.
        $users = [
            ['username' => 'WY00',   'name' => 'Dr. Willibrod Yehowa', 'email' => 'admin@kadefinance.co.tz',    'role' => $superAdminRole->id, 'account_type' => 'Super',   'institution_id' => null,   'branch_id' => null],
            ['username' => 'admin',  'name' => 'Institution Director',  'email' => 'site@kadefinance.co.tz',    'role' => $directorRole->id,  'account_type' => 'Director', 'institution_id' => $inst->id, 'branch_id' => $defaultBranch->id],
            ['username' => 'kevin',  'name' => 'Kevin Mwas',            'email' => 'kevin@kadefinance.co.tz',   'role' => $loanOfficerRole->id, 'account_type' => 'Loan Officer', 'institution_id' => $inst->id, 'branch_id' => $defaultBranch->id],
            ['username' => 'glass',  'name' => 'Glass John',            'email' => 'glass@kadefinance.co.tz',   'role' => $cashierRole->id,  'account_type' => 'Cashier',  'institution_id' => $inst->id, 'branch_id' => $defaultBranch->id],
        ];

        $userModels = [];
        foreach ($users as $u) {
            $user = User::create([
                'username'       => $u['username'],
                'name'           => $u['name'],
                'email'          => $u['email'],
                  'phone'         => '+255 700 000 000',
                'email_verified_at' => now(),
                'password'       => 'password',
                'account_type'   => $u['account_type'],
                'institution_id' => $u['institution_id'],
                'branch_id'      => $u['branch_id'],
                'is_active'      => true,
            ]);

            $user->roles()->attach($u['role']);
            $userModels[$u['username']] = $user;
        }

        // ============ CENTERS ============
        $centers = ['Keko', 'Mwanjelwa', 'Mikocheni', 'Kinondoni'];
        $centerModels = [];
        foreach ($centers as $c) {
            $centerModels[] = Center::create([
                'name' => $c,
                'code' => strtoupper(substr($c, 0, 3)) . '-' . str_pad(array_search($c, $centers) + 1, 3, '0', STR_PAD_LEFT),
                'institution_id' => $inst->id,
                'branch_id' => $defaultBranch->id,
                'is_active' => true,
            ]);
        }

        // ============ CHART OF ACCOUNTS ============
        $coaData = [
            // Assets
            ['code' => '1000', 'name' => 'Cash in Hand',             'type' => 'Asset',  'nb' => 'Debit'],
            ['code' => '1100', 'name' => 'Bank Accounts',            'type' => 'Asset',  'nb' => 'Debit'],
            ['code' => '1200', 'name' => 'Petty Cash',               'type' => 'Asset',  'nb' => 'Debit'],
            ['code' => '1300', 'name' => 'Cash at Bank',             'type' => 'Asset',  'nb' => 'Debit'],
            ['code' => '1400', 'name' => 'Mobile Money',             'type' => 'Asset',  'nb' => 'Debit'],
            ['code' => '1500', 'name' => 'Loans Portfolio',          'type' => 'Asset',  'nb' => 'Debit'],
            ['code' => '1510', 'name' => 'Loan Loss Provision',      'type' => 'Asset',  'nb' => 'Credit'],
            ['code' => '1550', 'name' => 'Savings Deposit Due',      'type' => 'Asset',  'nb' => 'Debit'],
            ['code' => '1600', 'name' => 'Fixed Deposit Accounts',   'type' => 'Asset',  'nb' => 'Debit'],
            ['code' => '1700', 'name' => 'Furniture & Equipment',    'type' => 'Asset',  'nb' => 'Debit'],
            ['code' => '1800', 'name' => 'Accumulated Depreciation', 'type' => 'Asset',  'nb' => 'Credit'],
            ['code' => '1900', 'name' => 'Prepaid Expenses',         'type' => 'Asset',  'nb' => 'Debit'],

            // Liabilities
            ['code' => '2000', 'name' => 'Client Savings Liab.',     'type' => 'Liability', 'nb' => 'Credit'],
            ['code' => '2100', 'name' => 'Fixed Deposit Liab.',      'type' => 'Liability', 'nb' => 'Credit'],
            ['code' => '2200', 'name' => 'Recurring Deposit Liab.',  'type' => 'Liability', 'nb' => 'Credit'],
            ['code' => '2300', 'name' => 'Accounts Payable',         'type' => 'Liability', 'nb' => 'Credit'],
            ['code' => '2400', 'name' => 'Accrued Interest Payable', 'type' => 'Liability', 'nb' => 'Credit'],
            ['code' => '2500', 'name' => 'Tax Payable',              'type' => 'Liability', 'nb' => 'Credit'],
            ['code' => '2600', 'name' => 'Bank Loans',               'type' => 'Liability', 'nb' => 'Credit'],
            ['code' => '2700', 'name' => 'Deposits from Members',    'type' => 'Liability', 'nb' => 'Credit'],

            // Equity
            ['code' => '3000', 'name' => 'Share Capital',            'type' => 'Equity', 'nb' => 'Credit'],
            ['code' => '3100', 'name' => 'Retained Earnings',        'type' => 'Equity', 'nb' => 'Credit'],
            ['code' => '3200', 'name' => 'Statutory Reserve',        'type' => 'Equity', 'nb' => 'Credit'],
            ['code' => '3300', 'name' => 'Capital Reserve',          'type' => 'Equity', 'nb' => 'Credit'],

            // Income
            ['code' => '4000', 'name' => 'Interest Income – Loans',     'type' => 'Income', 'nb' => 'Credit'],
            ['code' => '4100', 'name' => 'Penalty Income',              'type' => 'Income', 'nb' => 'Credit'],
            ['code' => '4200', 'name' => 'Processing Fee Income',       'type' => 'Income', 'nb' => 'Credit'],
            ['code' => '4300', 'name' => 'Insurance Fee Income',        'type' => 'Income', 'nb' => 'Credit'],
            ['code' => '4400', 'name' => 'Interest on Savings',         'type' => 'Income', 'nb' => 'Credit'],
            ['code' => '4500', 'name' => 'Foreign Exchange Income',     'type' => 'Income', 'nb' => 'Credit'],
            ['code' => '4600', 'name' => 'Investment Income',           'type' => 'Income', 'nb' => 'Credit'],

            // Expenses
            ['code' => '5000', 'name' => 'Interest on Deposits',    'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '5100', 'name' => 'Salaries & Wages',        'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '5200', 'name' => 'Staff Benefits',          'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '5300', 'name' => 'Office Rent',             'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '5400', 'name' => 'Utilities',               'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '5500', 'name' => 'Loan Loss Provision Exp', 'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '5600', 'name' => 'Depreciation',            'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '5700', 'name' => 'Marketing & Advertising', 'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '5800', 'name' => 'Professional Fees',       'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '5900', 'name' => 'Office Supplies',         'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '6000', 'name' => 'Travel & Transport',      'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '6100', 'name' => 'Insurance',               'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '6200', 'name' => 'Communication',           'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '6300', 'name' => 'Bank Charges',            'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '6400', 'name' => 'Tax Expense',             'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '6500', 'name' => 'Interest Expense',        'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '6600', 'name' => 'Audit & Accounting Fees', 'type' => 'Expense', 'nb' => 'Debit'],
            ['code' => '6700', 'name' => 'Miscellaneous Expense',   'type' => 'Expense', 'nb' => 'Debit'],
        ];

        $coaModels = [];
        foreach ($coaData as $c) {
            $coaModels[$c['code']] = Coa::create([
                'code' => $c['code'],
                'name' => $c['name'],
                'type' => $c['type'],
                'normal_balance' => $c['nb'],
                'institution_id' => $inst->id,
                'is_active' => true,
            ]);
        }

        // ============ LOAN PRODUCTS ============
        $lp1 = LoanProduct::create([
            'name' => 'Agricultural Loan',
            'code' => 'LP-001',
            'description' => 'Loan for agricultural activities',
            'interest_method' => 'declining_balance',
            'interest_rate' => 2.5,
            'min_amount' => 500000,
            'max_amount' => 10000000,
            'min_duration' => 3,
            'max_duration' => 24,
            'duration_unit' => 'months',
            'processing_fee_pct' => 1.5,
            'insurance_pct' => 0.5,
            'penalty_rate' => 0.5,
            'institution_id' => $inst->id,
            'created_by' => $userModels['admin']->id,
            'is_active' => true,
        ]);

        $lp2 = LoanProduct::create([
            'name' => 'Business Loan',
            'code' => 'LP-002',
            'description' => 'Loan for business expansion',
            'interest_method' => 'flat',
            'interest_rate' => 3.0,
            'min_amount' => 200000,
            'max_amount' => 20000000,
            'min_duration' => 6,
            'max_duration' => 36,
            'duration_unit' => 'months',
            'processing_fee_pct' => 2.0,
            'insurance_pct' => 1.0,
            'penalty_rate' => 1.0,
            'institution_id' => $inst->id,
            'created_by' => $userModels['admin']->id,
            'is_active' => true,
        ]);

        $lp3 = LoanProduct::create([
            'name' => 'Salary Loan',
            'code' => 'LP-003',
            'description' => 'Loan for salaried individuals',
            'interest_method' => 'declining_balance',
            'interest_rate' => 2.0,
            'min_amount' => 100000,
            'max_amount' => 5000000,
            'min_duration' => 1,
            'max_duration' => 12,
            'duration_unit' => 'months',
            'processing_fee_pct' => 1.0,
            'insurance_pct' => 0.5,
            'institution_id' => $inst->id,
            'created_by' => $userModels['admin']->id,
            'is_active' => true,
        ]);

        // ============ SAVINGS PRODUCTS ============
        $sp1 = SavingsProduct::create([
            'name' => 'Ordinary Savings',
            'code' => 'SP-001',
            'type' => 'savings',
            'interest_rate' => 5.0,
            'min_balance' => 10000,
            'min_deposit' => 5000,
            'min_withdrawal' => 5000,
            'max_withdrawal_per_day' => 1000000,
            'interest_frequency' => 'monthly',
            'institution_id' => $inst->id,
            'created_by' => $userModels['admin']->id,
            'is_active' => true,
        ]);

        $sp2 = SavingsProduct::create([
            'name' => 'Junior Savings',
            'code' => 'SP-002',
            'type' => 'savings',
            'interest_rate' => 7.0,
            'min_balance' => 0,
            'min_deposit' => 1000,
            'min_withdrawal' => 1000,
            'max_withdrawal_per_day' => 500000,
            'institution_id' => $inst->id,
            'created_by' => $userModels['admin']->id,
            'is_active' => true,
        ]);

        $fd1 = SavingsProduct::create([
            'name' => 'Fixed Deposit 6M',
            'code' => 'FD-001',
            'type' => 'fixed_deposit',
            'interest_rate' => 9.0,
            'min_deposit' => 100000,
            'lock_in_period_days' => 180,
            'institution_id' => $inst->id,
            'created_by' => $userModels['admin']->id,
            'is_active' => true,
        ]);

        $fd2 = SavingsProduct::create([
            'name' => 'Fixed Deposit 12M',
            'code' => 'FD-002',
            'type' => 'fixed_deposit',
            'interest_rate' => 11.5,
            'min_deposit' => 200000,
            'lock_in_period_days' => 360,
            'institution_id' => $inst->id,
            'created_by' => $userModels['admin']->id,
            'is_active' => true,
        ]);

        // ============ SAMPLE CLIENTS & GROUPS ============
        $sampleClients = [
            ['first_name' => 'John',    'last_name' => 'Mwakasege', 'gender' => 'Male',   'phone' => '+255 712 345 001', 'occupation' => 'Farmer'],
            ['first_name' => 'Mary',    'last_name' => 'Komba',     'gender' => 'Female', 'phone' => '+255 723 456 002', 'occupation' => 'Business Owner'],
            ['first_name' => 'James',   'last_name' => 'Otieno',    'gender' => 'Male',   'phone' => '+255 734 567 003', 'occupation' => 'Teacher'],
            ['first_name' => 'Grace',   'last_name' => 'Kimaro',    'gender' => 'Female', 'phone' => '+255 745 678 004', 'occupation' => 'Nurse'],
            ['first_name' => 'Peter',   'last_name' => 'Mwangi',    'gender' => 'Male',   'phone' => '+255 756 789 005', 'occupation' => 'Driver'],
            ['first_name' => 'Sarah',   'last_name' => 'Lugira',    'gender' => 'Female', 'phone' => '+255 767 890 006', 'occupation' => 'Farmer'],
            ['first_name' => 'David',   'last_name' => 'Nchimbi',   'gender' => 'Male',   'phone' => '+255 778 901 007', 'occupation' => 'Business Owner'],
            ['first_name' => 'Fatima',  'last_name' => 'Abdullah',  'gender' => 'Female', 'phone' => '+255 789 012 008', 'occupation' => 'Tailor'],
            ['first_name' => 'Emmanuel','last_name' => 'Mushi',     'gender' => 'Male',   'phone' => '+255 790 123 009', 'occupation' => 'Mechanic'],
            ['first_name' => 'Happiness','last_name' => 'Nyirenda', 'gender' => 'Female', 'phone' => '+255 701 234 010', 'occupation' => 'Hotel Owner'],
        ];

        $clientModels = [];
        foreach ($sampleClients as $i => $c) {
            $clientModels[] = Client::create([
                'client_no' => 'CUS-KDL-' . str_pad($i + 1, 5, '0', STR_PAD_LEFT),
                'first_name' => $c['first_name'],
                'last_name' => $c['last_name'],
                'gender' => $c['gender'],
                'phone' => $c['phone'],
                'occupation' => $c['occupation'],
                'institution_id' => $inst->id,
                'branch_id' => $defaultBranch->id,
                'is_active' => true,
            ]);
        }

        // Groups
        $group1 = Group::create([
            'name' => 'Keko Self-Help Group', 'code' => 'GRP-0001',
            'institution_id' => $inst->id, 'branch_id' => $defaultBranch->id,
            'center_id' => $centerModels[0]->id, 'is_active' => true,
        ]);

        $group2 = Group::create([
            'name' => 'Mwanjelwa Women Group', 'code' => 'GRP-0002',
            'institution_id' => $inst->id, 'branch_id' => $defaultBranch->id,
            'center_id' => $centerModels[1]->id, 'is_active' => true,
        ]);

        // Assign clients to groups
        $group1->members()->attach([$clientModels[0]->id, $clientModels[2]->id, $clientModels[4]->id, $clientModels[8]->id]);
        $group2->members()->attach([$clientModels[1]->id, $clientModels[3]->id, $clientModels[5]->id, $clientModels[9]->id]);

        // ============ SAMPLE LOANS ============
        $kevin = $userModels['kevin'];

        $samples = [
            ['client' => 0, 'product' => $lp1, 'amount' => 2000000, 'tenor' => 12, 'daysAgo' => 45, 'status' => 'Disbursed'],
            ['client' => 1, 'product' => $lp2, 'amount' => 5000000, 'tenor' => 24, 'daysAgo' => 30, 'status' => 'Disbursed'],
            ['client' => 2, 'product' => $lp3, 'amount' => 1000000, 'tenor' => 6,  'daysAgo' => 15, 'status' => 'Disbursed'],
            ['client' => 3, 'product' => $lp1, 'amount' => 3000000, 'tenor' => 18, 'daysAgo' => 60, 'status' => 'Disbursed'],
            ['client' => 4, 'product' => $lp2, 'amount' => 1500000, 'tenor' => 12, 'daysAgo' => 7,  'status' => 'Pending'],
            ['client' => 5, 'product' => $lp3, 'amount' => 800000,  'tenor' => 6,  'daysAgo' => 3,  'status' => 'Pending'],
            ['client' => 6, 'product' => $lp1, 'amount' => 4000000, 'tenor' => 12, 'daysAgo' => 90, 'status' => 'Paid'],
            ['client' => 7, 'product' => $lp2, 'amount' => 2500000, 'tenor' => 18, 'daysAgo' => 20, 'status' => 'Disbursed'],
        ];

        foreach ($samples as $i => $s) {
            $client = $clientModels[$s['client']];
            $date = Carbon::now()->subDays($s['daysAgo']);
            $maturity = $date->copy()->addMonths($s['tenor']);
            $processingFee = round($s['amount'] * $s['product']->processing_fee_pct / 100);
            $insuranceFee = round($s['amount'] * $s['product']->insurance_pct / 100);

            $loan = Loan::create([
                'loan_no' => 'LN-KDL-' . str_pad($i + 1, 6, '0', STR_PAD_LEFT),
                'product_id' => $s['product']->id,
                'client_id' => $client->id,
                'applied_amount' => $s['amount'],
                'approved_amount' => $s['amount'],
                'disbursed_amount' => $s['amount'],
                'tenor' => $s['tenor'],
                'tenor_unit' => 'months',
                'interest_rate' => $s['product']->interest_rate,
                'status' => $s['status'],
                'application_date' => $date->copy()->subDays(3)->toDateString(),
                'approval_date' => $date->copy()->subDays(1)->toDateString(),
                'approved_by' => $userModels['admin']->id,
                'disbursement_date' => $date->toDateString(),
                'disbursed_by' => $userModels['admin']->id,
                'maturity_date' => $maturity->toDateString(),
                'processing_fee' => $processingFee,
                'insurance_fee' => $insuranceFee,
                'loan_officer_id' => $kevin->id,
                'institution_id' => $inst->id,
                'branch_id' => $defaultBranch->id,
                'created_by' => $userModels['admin']->id,
            ]);

            // Generate schedule
            $principalPerMonth = $s['amount'] / $s['tenor'];
            $balance = $s['amount'];
            $firstDue = $date->copy()->addMonth();

            for ($m = 1; $m <= $s['tenor']; $m++) {
                $interest = $s['product']->interest_method === 'flat'
                    ? round($s['amount'] * $s['product']->interest_rate / 100)
                    : round($balance * $s['product']->interest_rate / 100);
                $p = $m === $s['tenor'] ? $balance : $principalPerMonth;
                $total = $p + $interest;
                $balance = max(0, $balance - $p);

                $status = 'Pending';
                $paidPrincipal = 0;
                $paidInterest = 0;
                $paidTotal = 0;
                $paidAt = null;

                if ($s['status'] !== 'Pending') {
                    if ($m <= intval($s['tenor'] * 0.4) && $s['status'] !== 'Paid') {
                        $status = 'Paid';
                        $paidPrincipal = $p;
                        $paidInterest = $interest;
                        $paidTotal = $total;
                        $paidAt = $firstDue->copy()->addMonths($m - 1);
                    } elseif ($s['status'] === 'Paid') {
                        $status = 'Paid';
                        $paidPrincipal = $p;
                        $paidInterest = $interest;
                        $paidTotal = $total;
                        $paidAt = $firstDue->copy()->addMonths($m - 1);
                    }
                }

                RepaymentSchedule::create([
                    'loan_id' => $loan->id,
                    'installment_no' => $m,
                    'start_date' => $date->toDateString(),
                    'due_date' => $firstDue->copy()->addMonths($m - 1)->toDateString(),
                    'principal' => $p,
                    'interest' => $interest,
                    'fees' => 0,
                    'penalty' => 0,
                    'total' => $total,
                    'paid_principal' => $paidPrincipal,
                    'paid_interest' => $paidInterest,
                    'paid_fees' => 0,
                    'paid_penalty' => 0,
                    'paid_total' => $paidTotal,
                    'balance' => max(0, $total - $paidTotal),
                    'status' => $status,
                    'paid_at' => $paidAt,
                ]);
            }

            // Generate repayments for paid installments
            if ($s['status'] !== 'Pending') {
                $installments = $loan->schedules()->where('status', 'Paid')->get();
                $repaymentNo = 1;

                foreach ($installments as $instSch) {
                    LoanRepayment::create([
                        'loan_id' => $loan->id,
                        'payment_no' => 'RCP-' . str_pad($repaymentNo + $i * 100, 6, '0', STR_PAD_LEFT),
                        'payment_date' => $instSch->paid_at?->toDateString() ?? $date->copy()->addMonths($instSch->installment_no)->toDateString(),
                        'amount' => $instSch->paid_total,
                        'principal' => $instSch->paid_principal,
                        'interest' => $instSch->paid_interest,
                        'fees' => $instSch->paid_fees,
                        'penalty' => $instSch->paid_penalty,
                        'payment_method' => 'Cash',
                        'created_by' => $kevin->id,
                    ]);
                    $repaymentNo++;
                }

                if ($s['status'] === 'Paid') {
                    $loan->update(['closed_date' => Carbon::now()->subDays(5)->toDateString()]);
                }
            }
        }

        // ============ SAMPLE SAVINGS ACCOUNTS ============
        $sampleSavings = [
            ['client' => 0, 'product' => $sp1, 'balance' => 250000],
            ['client' => 1, 'product' => $sp1, 'balance' => 890000],
            ['client' => 2, 'product' => $sp2, 'balance' => 125000],
            ['client' => 3, 'product' => $sp1, 'balance' => 1500000],
            ['client' => 5, 'product' => $sp1, 'balance' => 320000],
            ['client' => 6, 'product' => $sp1, 'balance' => 540000],
        ];

        $sampleSavingsNo = 1;
        foreach ($sampleSavings as $ss) {
            $client = $clientModels[$ss['client']];
            $sAccount = SavingsAccount::create([
                'account_no' => 'ACC-' . str_pad($sampleSavingsNo, 6, '0', STR_PAD_LEFT),
                'client_id' => $client->id,
                'product_id' => $ss['product']->id,
                'balance' => $ss['balance'],
                'interest_rate' => $ss['product']->interest_rate,
                'institution_id' => $inst->id,
                'branch_id' => $defaultBranch->id,
                'status' => 'Active',
                'opened_at' => Carbon::now()->subMonths(6),
                'created_by' => $userModels['admin']->id,
            ]);

            SavingsTransaction::create([
                'savings_account_id' => $sAccount->id,
                'type' => 'Deposit',
                'amount' => $ss['balance'],
                'balance_before' => 0,
                'balance_after' => $ss['balance'],
                'reference' => 'DEP-' . str_pad($sampleSavingsNo * 10, 6, '0', STR_PAD_LEFT),
                'description' => 'Opening deposit',
                'created_by' => $userModels['admin']->id,
            ]);

            $sampleSavingsNo++;
        }

        $this->call([
            JournalEntrySeeder::class,
        ]);

        $this->command->info('✓ Database seeded successfully!');
        $this->command->info('Login credentials:');
        $this->command->info('  Super Admin: WY00 / password');
        $this->command->info('  Admin:       admin / password');
        $this->command->info('  Loan Officer: kevin / password');
        $this->command->info('  Cashier:      glass / password');
    }
}