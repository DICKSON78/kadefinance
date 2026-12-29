<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Until now the two marks were stored and never read: everything was taxed and carried NSSF.
        DB::table('payroll_payheads')->update(['is_taxable' => true, 'is_pf_applicable' => true]);
        Schema::table('payroll_payheads', function (Blueprint $table) {
            $table->boolean('is_taxable')->default(true)->change();
            $table->boolean('is_pf_applicable')->default(true)->change();
        });

        Schema::create('payroll_extras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('payroll_employees')->cascadeOnDelete();
            $table->string('payroll_month', 7);
            $table->string('kind', 60);
            $table->decimal('hours', 6, 2)->nullable();
            $table->decimal('amount', 18, 2);
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'payroll_month']);
        });

        Schema::create('staff_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('payroll_employees')->cascadeOnDelete();
            $table->string('lender', 120);
            $table->string('reference_no', 100)->nullable();
            $table->decimal('opening_balance', 18, 2)->nullable();
            $table->decimal('percent_of_basic', 5, 2)->nullable();
            $table->decimal('monthly_amount', 18, 2)->nullable();
            $table->string('first_month', 7);
            $table->string('status', 20)->default('Active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('payroll_salary_breakdowns', function (Blueprint $table) {
            $table->foreignId('staff_loan_id')->nullable()->constrained('staff_loans')->restrictOnDelete();
        });
        Schema::table('payroll_salaries', fn (Blueprint $table) => $table->decimal('taxable_pay', 18, 2)->nullable());
        Schema::table('payroll_employees', fn (Blueprint $table) => $table->string('exit_kind', 60)->nullable());
    }

    public function down(): void
    {
        Schema::table('payroll_employees', fn (Blueprint $table) => $table->dropColumn('exit_kind'));
        Schema::table('payroll_salaries', fn (Blueprint $table) => $table->dropColumn('taxable_pay'));
        Schema::table('payroll_salary_breakdowns', fn (Blueprint $table) => $table->dropConstrainedForeignId('staff_loan_id'));
        Schema::dropIfExists('staff_loans');
        Schema::dropIfExists('payroll_extras');
    }
};
