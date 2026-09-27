<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixed_deposits', function (Blueprint $table) {
            $table->id();
            $table->string('deposit_no')->unique();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('savings_products')->cascadeOnDelete();
            $table->decimal('principal_amount', 18, 2);
            $table->decimal('interest_rate', 8, 4);
            $table->integer('tenor_days');
            $table->date('start_date');
            $table->date('maturity_date');
            $table->decimal('expected_interest', 18, 2)->default(0);
            $table->decimal('maturity_amount', 18, 2)->default(0);
            $table->boolean('auto_renewal')->default(false);
            $table->string('status')->default('Active')->index();
            $table->date('closed_date')->nullable();
            $table->decimal('early_close_penalty', 18, 2)->default(0);
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('recurring_deposits', function (Blueprint $table) {
            $table->id();
            $table->string('deposit_no')->unique();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('savings_products')->cascadeOnDelete();
            $table->decimal('installment_amount', 18, 2);
            $table->decimal('interest_rate', 8, 4);
            $table->string('installment_frequency')->default('monthly');
            $table->integer('total_installments');
            $table->integer('paid_installments')->default(0);
            $table->decimal('balance', 18, 2)->default(0);
            $table->date('start_date');
            $table->date('maturity_date')->nullable();
            $table->string('status')->default('Active')->index();
            $table->date('closed_date')->nullable();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('recurring_deposit_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurring_deposit_id')->constrained('recurring_deposits')->cascadeOnDelete();
            $table->integer('installment_no');
            $table->decimal('amount', 18, 2);
            $table->date('due_date');
            $table->date('paid_date')->nullable();
            $table->string('status')->default('Pending');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_deposit_installments');
        Schema::dropIfExists('recurring_deposits');
        Schema::dropIfExists('fixed_deposits');
    }
};