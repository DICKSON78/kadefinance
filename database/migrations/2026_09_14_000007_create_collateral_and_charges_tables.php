<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collateral_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('collaterals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained('loans')->cascadeOnDelete();
            $table->foreignId('collateral_type_id')->constrained('collateral_types')->cascadeOnDelete();
            $table->text('description')->nullable();
            $table->decimal('value', 18, 2);
            $table->date('valuation_date')->nullable();
            $table->string('document_ref')->nullable();
            $table->string('status')->default('Active')->index();
            $table->timestamp('released_at')->nullable();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('charges', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('charge_type')->default('flat');
            $table->decimal('amount', 18, 2)->default(0);
            $table->decimal('percentage', 8, 4)->default(0);
            $table->string('collection_type')->default('disbursement');
            $table->string('payment_mode')->default('deduct_from_loan');
            $table->unsignedBigInteger('income_account_id')->nullable();
            $table->unsignedBigInteger('receivable_account_id')->nullable();
            $table->boolean('is_penalty')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('module')->default('loan');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->text('description')->nullable();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('charge_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('charge_id')->constrained('charges')->cascadeOnDelete();
            $table->string('reference_type');
            $table->unsignedBigInteger('reference_id');
            $table->decimal('amount', 18, 2);
            $table->timestamp('collected_at')->nullable();
            $table->unsignedBigInteger('journal_id')->nullable();
            $table->string('status')->default('Pending');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['reference_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charge_applications');
        Schema::dropIfExists('charges');
        Schema::dropIfExists('collaterals');
        Schema::dropIfExists('collateral_types');
    }
};