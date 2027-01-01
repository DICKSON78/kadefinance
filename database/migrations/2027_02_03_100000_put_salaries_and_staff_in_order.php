<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What an employee earned from which day, so that a raise never reaches back into an older month.
        Schema::create('staff_pays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('payroll_employees')->cascadeOnDelete();
            $table->decimal('basic_salary', 18, 2);
            $table->date('effective_from');
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'effective_from']);
        });

        Schema::table('payroll_employees', function (Blueprint $table) {
            $table->boolean('is_resident')->default(true);
            $table->boolean('is_secondary')->default(false);
            $table->string('pay_method', 20)->default('Bank');
            $table->string('phone_network', 40)->nullable();
            $table->string('phone_money_no', 40)->nullable();
            $table->unsignedTinyInteger('work_days')->nullable();
        });

        Schema::table('payroll_salaries', fn (Blueprint $table) => $table->decimal('benefits', 18, 2)->default(0));
        Schema::table('staff_loans', fn (Blueprint $table) => $table->foreignId('loan_id')->nullable()->constrained('loans')->restrictOnDelete());
        Schema::table('payroll_salary_breakdowns', fn (Blueprint $table) => $table->foreignId('loan_repayment_id')->nullable()->constrained('loan_repayments')->restrictOnDelete());

        Schema::table('statutory_payments', function (Blueprint $table) {
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reversal_reason')->nullable();
        });

        Schema::table('payroll_leaves', function (Blueprint $table) {
            $table->date('expected_on')->nullable();
            $table->boolean('is_granted')->default(false);
        });

        // A house, a car or a cheap loan is income to the tax authority, though no money is paid.
        Schema::create('staff_benefits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('payroll_employees')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('description')->nullable();
            $table->json('details');
            $table->string('first_month', 7);
            $table->string('last_month', 7)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('staff_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('payroll_employees')->cascadeOnDelete();
            $table->date('spent_on');
            $table->string('description');
            $table->decimal('amount', 18, 2);
            $table->string('status', 20)->default('Pending');
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->string('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'status']);
        });

        Schema::create('staff_appraisals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('payroll_employees')->cascadeOnDelete();
            $table->string('title', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->json('goals');
            $table->timestamp('self_at')->nullable();
            $table->string('self_note', 2000)->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 2000)->nullable();
            $table->decimal('score', 4, 2)->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->string('answer', 2000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'title', 'starts_on']);
        });

        Schema::create('job_openings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 120);
            $table->string('department', 120)->nullable();
            $table->unsignedSmallInteger('places')->default(1);
            $table->date('closes_on')->nullable();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('Open');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('job_applicants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_opening_id')->constrained()->cascadeOnDelete();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('gender', 20)->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('stage', 20)->default('Applied');
            $table->dateTime('interview_at')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->string('note', 1000)->nullable();
            $table->foreignId('employee_id')->nullable()->constrained('payroll_employees')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['job_applicants', 'job_openings', 'staff_appraisals', 'staff_claims', 'staff_benefits', 'staff_pays'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('payroll_leaves', fn (Blueprint $table) => $table->dropColumn(['expected_on', 'is_granted']));
        Schema::table('statutory_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reversed_by');
            $table->dropColumn(['reversed_at', 'reversal_reason']);
        });
        Schema::table('payroll_salary_breakdowns', fn (Blueprint $table) => $table->dropConstrainedForeignId('loan_repayment_id'));
        Schema::table('staff_loans', fn (Blueprint $table) => $table->dropConstrainedForeignId('loan_id'));
        Schema::table('payroll_salaries', fn (Blueprint $table) => $table->dropColumn('benefits'));
        Schema::table('payroll_employees', fn (Blueprint $table) => $table->dropColumn(['is_resident', 'is_secondary', 'pay_method', 'phone_network', 'phone_money_no', 'work_days']));
    }
};
