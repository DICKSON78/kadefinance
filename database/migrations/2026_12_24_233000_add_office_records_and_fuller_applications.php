<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->applications();
        $this->staff();
        $this->assets();
    }

    private function applications(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->cascadeOnDelete();
            $table->morphs('documentable');
            $table->string('type', 80);
            $table->string('name');
            $table->string('path');
            $table->unsignedInteger('size')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->foreignId('group_id')->nullable()->constrained('groups')->nullOnDelete();
            $table->string('repayment_source')->nullable();
            $table->decimal('monthly_income', 18, 2)->nullable()->comment('As stated on the application');
            $table->decimal('monthly_expenses', 18, 2)->nullable();
            $table->decimal('other_installments', 18, 2)->nullable()->comment('Paid each month on loans elsewhere');
            $table->string('payout_method', 40)->nullable();
            $table->string('payout_account')->nullable();
        });

        Schema::table('guarantors', function (Blueprint $table) {
            $table->string('relationship')->nullable();
            $table->string('occupation')->nullable();
            $table->string('employer')->nullable();
            $table->decimal('monthly_income', 18, 2)->nullable();
            // The forms never asked for an ID as mandatory, so saving without one failed.
            $table->string('id_type')->nullable()->change();
            $table->string('id_number')->nullable()->change();
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->string('next_of_kin_name')->nullable();
            $table->string('next_of_kin_relationship')->nullable();
            $table->string('next_of_kin_phone', 60)->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_account_no', 60)->nullable();
            $table->string('check_no', 60)->nullable()->comment('Employee number at the employer');
            $table->string('vote_code', 60)->nullable();
            $table->string('department_code', 60)->nullable();
            $table->string('work_station')->nullable();
        });
    }

    private function staff(): void
    {
        Schema::table('payroll_employees', function (Blueprint $table) {
            $table->dropUnique(['emp_no']);
            $table->unique(['institution_id', 'emp_no']);
            $table->string('middle_name')->nullable();
            $table->string('marital_status', 40)->nullable();
            $table->string('nationality', 80)->nullable();
            $table->string('id_type', 60)->nullable();
            $table->string('id_number', 80)->nullable();
            $table->string('nssf_no', 60)->nullable();
            $table->string('tin', 60)->nullable();
            $table->string('bank_branch', 120)->nullable();
            $table->string('emergency_name')->nullable();
            $table->string('emergency_relationship', 80)->nullable();
            $table->string('emergency_phone', 60)->nullable();
            $table->string('place_of_recruitment')->nullable();
            $table->text('job_description')->nullable();
            $table->decimal('weekly_hours', 4, 1)->nullable();
            $table->date('probation_ends_on')->nullable();
            $table->date('contract_ends_on')->nullable();
            $table->string('exit_reason')->nullable();
        });

        Schema::table('payroll_salaries', function (Blueprint $table) {
            $table->decimal('working_days', 5, 1)->default(0)->change();
            $table->decimal('present_days', 5, 1)->default(0)->change();
            $table->decimal('lop_days', 5, 1)->default(0)->change();
            $table->decimal('paid_leaves', 5, 1)->default(0)->change();
        });

        Schema::create('staff_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('payroll_employees')->cascadeOnDelete();
            $table->date('day');
            $table->string('status', 20);
            $table->time('time_in')->nullable();
            $table->time('time_out')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'day']);
        });

        Schema::create('staff_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('payroll_employees')->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->unsignedSmallInteger('months');
            $table->string('first_month', 7)->comment('First payroll month that takes an installment');
            $table->string('reason')->nullable();
            $table->string('status', 20)->default('Pending')->index();
            $table->string('payment_method', 40)->nullable();
            $table->date('paid_on')->nullable();
            $table->string('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('staff_advance_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('advance_id')->constrained('staff_advances')->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->date('paid_on');
            $table->string('payment_method', 40);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('payroll_salary_breakdowns', function (Blueprint $table) {
            $table->foreignId('advance_id')->nullable()->constrained('staff_advances')->restrictOnDelete();
        });

        Schema::create('staff_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('payroll_employees')->cascadeOnDelete();
            $table->string('type', 40);
            $table->date('happened_on');
            $table->string('title');
            $table->text('details')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    private function assets(): void
    {
        Schema::create('fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('asset_no', 60);
            $table->string('name');
            $table->string('category', 80);
            $table->string('serial_no')->nullable();
            $table->decimal('cost', 18, 2);
            $table->decimal('residual_value', 18, 2)->default(0);
            $table->decimal('opening_depreciation', 18, 2)->default(0)->comment('Written off before the asset was registered here');
            $table->unsignedSmallInteger('life_months');
            $table->date('purchased_on');
            $table->date('depreciates_from');
            $table->string('payment_method', 40)->nullable()->comment('Null when the cost is already in the books');
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('payroll_employees')->nullOnDelete();
            $table->string('location')->nullable();
            $table->string('status', 20)->default('In use')->index();
            $table->date('disposed_on')->nullable();
            $table->decimal('disposal_proceeds', 18, 2)->nullable();
            $table->string('disposal_method', 40)->nullable();
            $table->string('disposal_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'asset_no']);
        });

        Schema::create('asset_depreciations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained('fixed_assets')->cascadeOnDelete();
            $table->string('month', 7);
            $table->decimal('amount', 18, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['asset_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_depreciations');
        Schema::dropIfExists('fixed_assets');
        Schema::dropIfExists('staff_records');
        Schema::table('payroll_salary_breakdowns', fn (Blueprint $table) => $table->dropConstrainedForeignId('advance_id'));
        Schema::dropIfExists('staff_advance_payments');
        Schema::dropIfExists('staff_advances');
        Schema::dropIfExists('staff_attendances');

        Schema::table('payroll_employees', function (Blueprint $table) {
            $table->unique('emp_no');
            // The institution's foreign key needs an index of its own before the shared one goes.
            $table->index('institution_id');
            $table->dropUnique(['institution_id', 'emp_no']);
            $table->dropColumn([
                'middle_name', 'marital_status', 'nationality', 'id_type', 'id_number', 'nssf_no', 'tin', 'bank_branch',
                'emergency_name', 'emergency_relationship', 'emergency_phone', 'place_of_recruitment', 'job_description',
                'weekly_hours', 'probation_ends_on', 'contract_ends_on', 'exit_reason',
            ]);
        });
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn([
            'next_of_kin_name', 'next_of_kin_relationship', 'next_of_kin_phone', 'bank_name', 'bank_account_no',
            'check_no', 'vote_code', 'department_code', 'work_station',
        ]));
        Schema::table('guarantors', fn (Blueprint $table) => $table->dropColumn(['relationship', 'occupation', 'employer', 'monthly_income']));
        Schema::table('loans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('group_id');
            $table->dropColumn(['repayment_source', 'monthly_income', 'monthly_expenses', 'other_installments', 'payout_method', 'payout_account']);
        });
        Schema::dropIfExists('documents');
    }
};
