<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tax and contributions that change on a day, what a salary could not cover, and payslips with a number that reach the employee. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paye_bands', fn (Blueprint $table) => $table->date('starts_on')->nullable());

        Schema::create('payroll_payhead_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payhead_id')->constrained('payroll_payheads')->cascadeOnDelete();
            $table->decimal('percentage_value', 8, 4);
            $table->date('starts_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['payhead_id', 'starts_on']);
        });

        Schema::table('payroll_extras', fn (Blueprint $table) => $table->foreignId('carried_from')->nullable()->constrained('payroll_salaries')->nullOnDelete());

        Schema::table('payroll_salaries', function (Blueprint $table): void {
            $table->char('slip_code', 16)->nullable()->unique();
            $table->timestamp('slip_due_at')->nullable()->index();
            $table->timestamp('slip_sent_at')->nullable();
            $table->string('slip_way', 40)->nullable();
            $table->timestamp('slip_seen_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payroll_salaries', function (Blueprint $table): void {
            $table->dropUnique(['slip_code']);
            $table->dropIndex(['slip_due_at']);
            $table->dropColumn(['slip_code', 'slip_due_at', 'slip_sent_at', 'slip_way', 'slip_seen_at']);
        });
        Schema::table('payroll_extras', fn (Blueprint $table) => $table->dropConstrainedForeignId('carried_from'));
        Schema::dropIfExists('payroll_payhead_rates');
        Schema::table('paye_bands', fn (Blueprint $table) => $table->dropColumn('starts_on'));
    }
};
