<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_employees', function (Blueprint $table) {
            $table->id();
            $table->string('emp_no', 60)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('gender', 20)->nullable();
            $table->date('dob')->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('address')->nullable();
            $table->string('designation', 120)->nullable();
            $table->string('department', 120)->nullable();
            $table->string('employment_type', 40)->nullable();
            $table->date('joining_date')->nullable();
            $table->date('exit_date')->nullable();
            $table->string('bank_name', 120)->nullable();
            $table->string('bank_account_no', 60)->nullable();
            $table->decimal('basic_salary', 18, 2)->default(0);
            $table->string('status', 40)->default('Active');
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payroll_payheads', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60);
            $table->string('name', 120);
            $table->string('type', 20)->default('Earning');
            $table->string('category', 60)->nullable();
            $table->boolean('is_taxable')->default(false);
            $table->boolean('is_pf_applicable')->default(false);
            $table->decimal('default_amount', 18, 2)->default(0);
            $table->boolean('is_percentage')->default(false);
            $table->foreignId('percentage_of')->nullable()->constrained('payroll_payheads')->nullOnDelete();
            $table->decimal('percentage_value', 8, 2)->default(0);
            $table->foreignId('coa_id')->nullable()->constrained('coas')->nullOnDelete();
            $table->string('status', 20)->default('Active');
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['code', 'institution_id']);
        });

        Schema::create('payroll_employee_payheads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('payroll_employees')->cascadeOnDelete();
            $table->foreignId('payhead_id')->constrained('payroll_payheads')->cascadeOnDelete();
            $table->decimal('amount', 18, 2)->default(0);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'payhead_id', 'effective_from'], 'emp_payhead_efrom_unique');
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->string('run_no', 60)->unique();
            $table->string('payroll_month', 7);
            $table->unsignedInteger('total_employees')->default(0);
            $table->decimal('total_gross', 18, 2)->default(0);
            $table->decimal('total_deductions', 18, 2)->default(0);
            $table->decimal('total_net', 18, 2)->default(0);
            $table->string('status', 20)->default('Completed');
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->foreignId('journal_id')->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('payroll_employees')->cascadeOnDelete();
            $table->string('payroll_month', 7);
            $table->foreignId('payroll_run_id')->nullable()->constrained('payroll_runs')->nullOnDelete();
            $table->decimal('basic_salary', 18, 2)->default(0);
            $table->decimal('total_earnings', 18, 2)->default(0);
            $table->decimal('total_deductions', 18, 2)->default(0);
            $table->decimal('gross_pay', 18, 2)->default(0);
            $table->decimal('net_pay', 18, 2)->default(0);
            $table->unsignedInteger('working_days')->default(0);
            $table->unsignedInteger('present_days')->default(0);
            $table->unsignedInteger('lop_days')->default(0);
            $table->unsignedInteger('paid_leaves')->default(0);
            $table->string('status', 20)->default('Draft');
            $table->date('payment_date')->nullable();
            $table->string('payment_mode', 40)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('journal_id')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'payroll_month']);
        });

        Schema::create('payroll_salary_breakdowns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_id')->constrained('payroll_salaries')->cascadeOnDelete();
            $table->foreignId('payhead_id')->nullable()->constrained('payroll_payheads')->nullOnDelete();
            $table->string('payhead_name', 120);
            $table->string('type', 20);
            $table->decimal('amount', 18, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('payroll_leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('payroll_employees')->cascadeOnDelete();
            $table->string('leave_type', 60);
            $table->date('leave_from');
            $table->date('leave_to');
            $table->unsignedInteger('total_days')->default(0);
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('Pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_leaves');
        Schema::dropIfExists('payroll_salary_breakdowns');
        Schema::dropIfExists('payroll_salaries');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('payroll_employee_payheads');
        Schema::dropIfExists('payroll_payheads');
        Schema::dropIfExists('payroll_employees');
    }
};