<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repayment_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained('loans')->cascadeOnDelete();
            $table->integer('installment_no');
            $table->date('due_date')->nullable();
            $table->date('start_date')->nullable();
            $table->decimal('principal', 18, 2)->default(0);
            $table->decimal('interest', 18, 2)->default(0);
            $table->decimal('fees', 18, 2)->default(0);
            $table->decimal('penalty', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->decimal('paid_principal', 18, 2)->default(0);
            $table->decimal('paid_interest', 18, 2)->default(0);
            $table->decimal('paid_fees', 18, 2)->default(0);
            $table->decimal('paid_penalty', 18, 2)->default(0);
            $table->decimal('paid_total', 18, 2)->default(0);
            $table->decimal('balance', 18, 2)->default(0);
            $table->string('status')->default('Pending')->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('loan_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained('loans')->cascadeOnDelete();
            $table->string('payment_no')->unique();
            $table->date('payment_date');
            $table->decimal('amount', 18, 2);
            $table->decimal('principal', 18, 2)->default(0);
            $table->decimal('interest', 18, 2)->default(0);
            $table->decimal('fees', 18, 2)->default(0);
            $table->decimal('penalty', 18, 2)->default(0);
            $table->string('payment_method')->default('cash');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('journal_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_repayments');
        Schema::dropIfExists('repayment_schedules');
    }
};