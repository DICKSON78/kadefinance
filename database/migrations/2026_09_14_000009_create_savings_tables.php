<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('savings_products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('type')->default('Demand')->comment('Demand,Fixed_Deposit,Recurring_Deposit,Goal');
            $table->decimal('interest_rate', 8, 4)->default(0);
            $table->string('interest_frequency')->default('monthly');
            $table->string('interest_posting_frequency')->default('monthly');
            $table->string('interest_method')->default('simple');
            $table->decimal('min_balance', 18, 2)->default(0);
            $table->decimal('min_balance_for_interest', 18, 2)->default(0);
            $table->decimal('min_deposit', 18, 2)->default(0);
            $table->decimal('min_withdrawal', 18, 2)->default(0);
            $table->decimal('max_withdrawal_per_day', 18, 2)->default(0);
            $table->integer('withdrawal_limit_count')->default(0);
            $table->integer('lock_in_period_days')->default(0);
            $table->string('days_in_year')->default('365');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('coa_liability')->nullable();
            $table->unsignedBigInteger('coa_interest_expense')->nullable();
            $table->unsignedBigInteger('coa_cash_account')->nullable();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('savings_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('account_no')->unique();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('savings_products')->cascadeOnDelete();
            $table->decimal('balance', 18, 2)->default(0);
            $table->decimal('interest_accrued', 18, 2)->default(0);
            $table->integer('tenor_days')->nullable();
            $table->date('maturity_date')->nullable();
            $table->decimal('maturity_amount', 18, 2)->nullable();
            $table->decimal('interest_rate', 8, 4)->nullable();
            $table->boolean('auto_renewal')->default(false);
            $table->integer('auto_renewal_count')->default(0);
            $table->string('status')->default('Active')->index();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('savings_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('savings_account_id')->constrained('savings_accounts')->cascadeOnDelete();
            $table->string('type')->comment('Deposit,Withdrawal,Interest,Fee,Transfer_In,Transfer_Out');
            $table->decimal('amount', 18, 2);
            $table->decimal('balance_before', 18, 2)->default(0);
            $table->decimal('balance_after', 18, 2)->default(0);
            $table->string('reference')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('journal_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('type');
        });

        Schema::create('interest_postings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained('savings_products')->nullOnDelete();
            $table->date('posting_date');
            $table->date('period_start');
            $table->date('period_end');
            $table->integer('total_accounts')->default(0);
            $table->decimal('total_interest', 18, 2)->default(0);
            $table->string('status')->default('Posted');
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('savings_account_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('savings_account_id')->constrained('savings_accounts')->cascadeOnDelete();
            $table->string('goal_name');
            $table->decimal('target_amount', 18, 2);
            $table->decimal('current_amount', 18, 2)->default(0);
            $table->date('target_date')->nullable();
            $table->string('status')->default('Active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('savings_account_goals');
        Schema::dropIfExists('interest_postings');
        Schema::dropIfExists('savings_transactions');
        Schema::dropIfExists('savings_accounts');
        Schema::dropIfExists('savings_products');
    }
};