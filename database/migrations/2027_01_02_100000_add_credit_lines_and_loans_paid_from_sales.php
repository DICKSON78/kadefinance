<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('line_no')->unique();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained('loan_products')->restrictOnDelete();
            $table->decimal('limit_amount', 18, 2);
            $table->boolean('is_revolving')->default(true)->comment('What is repaid can be taken again');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 10)->default('Waiting');
            $table->string('purpose')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('decided_on')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'status']);
        });
        // Every limit the line ever had, and why it moved.
        Schema::create('credit_line_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('credit_line_id')->constrained()->cascadeOnDelete();
            $table->decimal('limit_before', 18, 2);
            $table->decimal('limit_after', 18, 2);
            $table->date('ends_on');
            $table->string('reason');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('loan_products', function (Blueprint $table): void {
            $table->boolean('is_from_sales')->default(false)->comment('Repaid with a part of what the business sells');
            $table->decimal('sales_share', 5, 2)->default(0)->comment('Part of the sales that repays the loan, in %');
            $table->decimal('sales_near_pct', 5, 2)->default(90)->comment('Below this part of what was expected, a warning');
            $table->decimal('sales_breach_pct', 5, 2)->default(70)->comment('Below this part, the loan is off its course');
        });
        Schema::table('loans', function (Blueprint $table): void {
            $table->foreignId('credit_line_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('sales_share', 5, 2)->default(0);
            $table->decimal('expected_sales', 18, 2)->nullable()->comment('Sales of a month the installments were built on');
            $table->decimal('sales_near_pct', 5, 2)->default(0);
            $table->decimal('sales_breach_pct', 5, 2)->default(0);
        });
        Schema::create('loan_sales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('sales', 18, 2);
            $table->decimal('due', 18, 2)->comment('The share of these sales');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('loan_sales_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('expected', 18, 2);
            $table->decimal('received', 18, 2);
            $table->string('result', 10);
            $table->timestamps();
            $table->unique(['loan_id', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_sales_checks');
        Schema::dropIfExists('loan_sales');
        Schema::table('loans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('credit_line_id');
            $table->dropColumn(['sales_share', 'expected_sales', 'sales_near_pct', 'sales_breach_pct']);
        });
        Schema::table('loan_products', fn (Blueprint $table) => $table->dropColumn(['is_from_sales', 'sales_share', 'sales_near_pct', 'sales_breach_pct']));
        Schema::dropIfExists('credit_line_changes');
        Schema::dropIfExists('credit_lines');
    }
};
