<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('str_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('reference_no')->nullable();
            $table->string('complainant_name')->nullable();
            $table->string('account_no')->nullable();
            $table->date('transaction_date');
            $table->decimal('amount', 18, 2);
            $table->string('channel')->nullable()->comment('Cash, Bank, Mobile_Money');
            $table->string('reason');
            $table->text('description')->nullable();
            $table->string('status')->default('Logged')->comment('Logged, Filed, Under_Review');
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('biometric')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'transaction_date']);
        });

        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('complainant_name');
            $table->string('contact')->nullable();
            $table->string('channel')->nullable()->comment('Walk-in, Phone, Email, Letter');
            $table->string('category')->nullable()->comment('Loan, Savings, Charges, Staff, Other');
            $table->text('description');
            $table->string('priority')->default('Normal')->comment('Low, Normal, High');
            $table->string('status')->default('Open')->comment('Open, In_Progress, Resolved, Closed');
            $table->date('received_at');
            $table->text('response')->nullable();
            $table->date('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaints');
        Schema::dropIfExists('str_logs');
    }
};