<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addColumn('loan_repayments');
        $this->backfill('loan_repayments', 'loans');

        $this->addColumn('repayment_schedules');
        $this->backfill('repayment_schedules', 'loans');

        $this->addColumn('loan_fund_transactions');
        $this->backfill('loan_fund_transactions', 'loan_fund_accounts', 'loan_fund_account_id');

        $this->addColumn('collections');
        $this->backfill('collections', 'loans');

        $this->addColumn('savings_transactions');
        $this->backfill('savings_transactions', 'savings_accounts', 'savings_account_id');

        $this->addColumn('payroll_employee_payheads');
        $this->backfill('payroll_employee_payheads', 'payroll_employees', 'employee_id');

        $this->addColumn('payroll_salaries');
        $this->backfill('payroll_salaries', 'payroll_employees', 'employee_id');

        $this->addColumn('payroll_salary_breakdowns');
        $this->backfillThrough('payroll_salary_breakdowns', 'salary_id');

        $this->addColumn('payroll_leaves');
        $this->backfill('payroll_leaves', 'payroll_employees', 'employee_id');

        $this->addColumn('payroll_runs');
        if ($this->isMysql()) {
            DB::statement(
                'UPDATE payroll_runs pr
                 JOIN payroll_salaries s ON s.payroll_run_id = pr.id
                 JOIN payroll_employees e ON e.id = s.employee_id
                 SET pr.institution_id = COALESCE(pr.institution_id, e.institution_id)'
            );
        } else {
            $this->backfillThrough('payroll_runs', 'payroll_run_id');
        }

        $this->addColumn('center_meetings');
        $this->backfill('center_meetings', 'centers', 'center_id');

        $this->addColumn('center_meeting_attendance');
        $this->backfill('center_meeting_attendance', 'center_meetings', 'meeting_id');

        $this->addColumn('group_members');
        $this->backfill('group_members', 'groups', 'group_id');

        $this->addColumn('center_members');
        $this->backfill('center_members', 'centers', 'center_id');
    }

    protected function isMysql(): bool
    {
        return DB::connection()->getDriverName() === 'mysql';
    }

    protected function addColumn(string $table): void
    {
        if (! Schema::hasColumn($table, 'institution_id')) {
            Schema::table($table, function (Blueprint $b) {
                $b->foreignId('institution_id')->nullable()->after('id');
            });
        }
    }

    protected function backfill(string $child, string $parent, string $fk = 'loan_id'): void
    {
        if (! Schema::hasColumn($parent, 'institution_id')) {
            return;
        }

        if ($this->isMysql()) {
            DB::statement(
                "UPDATE `{$child}` c
                 JOIN `{$parent}` p ON p.id = c.{$fk}
                 SET c.institution_id = COALESCE(c.institution_id, p.institution_id)"
            );

            return;
        }

        // Portable loop for non-MySQL drivers (e.g. sqlite in tests/CI).
        $rows = DB::table($parent)->whereNotNull('institution_id')->select('id', 'institution_id')->get();
        foreach ($rows as $row) {
            DB::table($child)
                ->where($fk, $row->id)
                ->whereNull('institution_id')
                ->update(['institution_id' => $row->institution_id]);
        }
    }

    protected function backfillThrough(string $child, string $fk): void
    {
        // $child -> payroll_salaries -> payroll_employees (2-hop)
        if (! Schema::hasColumn('payroll_employees', 'institution_id')) {
            return;
        }

        if ($this->isMysql()) {
            DB::statement(
                "UPDATE {$child} b
                 JOIN payroll_salaries s ON s.id = b.{$fk}
                 JOIN payroll_employees e ON e.id = s.employee_id
                 SET b.institution_id = COALESCE(b.institution_id, e.institution_id)"
            );

            return;
        }

        $salaries = DB::table('payroll_salaries')
            ->join('payroll_employees', 'payroll_employees.id', '=', 'payroll_salaries.employee_id')
            ->whereNotNull('payroll_employees.institution_id')
            ->select('payroll_salaries.id', 'payroll_employees.institution_id')
            ->get();

        foreach ($salaries as $salary) {
            DB::table($child)
                ->where($fk, $salary->id)
                ->whereNull('institution_id')
                ->update(['institution_id' => $salary->institution_id]);
        }
    }

    public function down(): void
    {
        foreach (['loan_repayments', 'repayment_schedules', 'loan_fund_transactions',
            'collections', 'savings_transactions', 'payroll_employee_payheads',
            'payroll_salaries', 'payroll_salary_breakdowns', 'payroll_leaves',
            'payroll_runs', 'center_meetings', 'center_meeting_attendance',
            'group_members', 'center_members'] as $table) {
            if (Schema::hasColumn($table, 'institution_id')) {
                Schema::table($table, function (Blueprint $b) {
                    $b->dropColumn('institution_id');
                });
            }
        }
    }
};
