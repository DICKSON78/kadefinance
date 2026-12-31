<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money of a loan that a payment gateway sends for us, until it says what became of it.
        Schema::create('gateway_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_adjustment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('money_sending_id')->nullable()->constrained()->nullOnDelete();
            $table->string('order_reference', 20)->unique();
            $table->string('method', 20);
            $table->string('provider', 30)->nullable();
            $table->string('bic', 20)->nullable();
            $table->string('account_no', 40);
            $table->string('account_name', 120)->nullable();
            // The name the bank or network has for the account, when it said one.
            $table->string('found_name')->nullable();
            $table->decimal('amount', 18, 2);
            $table->decimal('fee', 18, 2)->default(0);
            $table->string('status', 20)->default('Waiting');
            $table->string('gateway_status', 30)->nullable();
            $table->string('gateway_id', 100)->nullable();
            $table->string('message', 500)->nullable();
            $table->unsignedSmallInteger('asked')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_payouts');
    }
};
