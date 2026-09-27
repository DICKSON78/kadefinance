<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->text('description')->nullable();
            $table->string('interest_method')->default('declining_balance');
            $table->string('amortization_type')->default('equal_installments');
            $table->string('repayment_strategy')->default('standard');
            $table->decimal('interest_rate', 8, 4)->default(0);
            $table->string('rate_frequency')->default('monthly');
            $table->string('repayment_frequency')->default('monthly');
            $table->decimal('min_amount', 18, 2)->default(0);
            $table->decimal('max_amount', 18, 2)->default(0);
            $table->integer('min_duration')->default(1);
            $table->integer('max_duration')->default(12);
            $table->string('duration_unit')->default('months');
            $table->decimal('processing_fee_pct', 8, 4)->default(0);
            $table->decimal('insurance_pct', 8, 4)->default(0);
            $table->decimal('penalty_rate', 8, 4)->default(0);
            $table->string('penalty_type')->default('percentage');
            $table->integer('grace_period_principal')->default(0);
            $table->integer('grace_period_interest')->default(0);
            $table->boolean('requires_collateral')->default(false);
            $table->integer('requires_guarantors')->default(0);
            $table->unsignedBigInteger('coa_loan_receivable')->nullable();
            $table->unsignedBigInteger('coa_interest_income')->nullable();
            $table->unsignedBigInteger('coa_fee_income')->nullable();
            $table->unsignedBigInteger('coa_penalty_income')->nullable();
            $table->unsignedBigInteger('coa_cash_account')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->string('loan_no')->unique();
            $table->foreignId('product_id')->constrained('loan_products')->cascadeOnDelete();
            $table->unsignedBigInteger('client_id');
            $table->string('client_type')->default('individual');
            $table->decimal('applied_amount', 18, 2);
            $table->decimal('approved_amount', 18, 2)->nullable();
            $table->decimal('disbursed_amount', 18, 2)->nullable();
            $table->integer('tenor');
            $table->string('tenor_unit')->default('months');
            $table->decimal('interest_rate', 8, 4)->nullable();
            $table->text('purpose')->nullable();
            $table->string('status')->default('Pending')->index();
            $table->date('application_date')->nullable()->index();
            $table->date('approval_date')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('disbursement_date')->nullable();
            $table->foreignId('disbursed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('maturity_date')->nullable();
            $table->date('closed_date')->nullable();
            $table->decimal('processing_fee', 18, 2)->default(0);
            $table->decimal('insurance_fee', 18, 2)->default(0);
            $table->decimal('total_deductions', 18, 2)->default(0);
            $table->unsignedBigInteger('guarantor1_id')->nullable();
            $table->unsignedBigInteger('guarantor2_id')->nullable();
            $table->text('collateral_details')->nullable();
            $table->foreignId('sector_id')->nullable()->constrained('sectors')->nullOnDelete();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('loan_officer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loans');
        Schema::dropIfExists('loan_products');
    }
};