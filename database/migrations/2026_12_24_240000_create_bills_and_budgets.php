<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('coa_id')->constrained('coas');
            $table->string('supplier');
            $table->string('bill_no', 100);
            $table->string('description');
            $table->decimal('amount', 18, 2);
            $table->decimal('paid', 18, 2)->default(0);
            $table->date('bill_date');
            $table->date('due_date');
            $table->dateTime('reversed_at')->nullable();
            $table->string('reversal_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'due_date']);
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_bill_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 18, 2);
            $table->date('paid_on');
            $table->string('payment_method', 20);
            $table->string('reference_no', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('coa_id')->constrained('coas')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('amount', 18, 2);
            $table->timestamps();
            $table->unique(['institution_id', 'coa_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budgets');
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('supplier_bills');
    }
};
