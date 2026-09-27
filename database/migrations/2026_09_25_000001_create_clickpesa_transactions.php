<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clickpesa_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('institution_id')->nullable()->index();
            $table->unsignedBigInteger('loan_id')->nullable()->index();
            $table->unsignedBigInteger('client_id')->nullable()->index();
            $table->string('order_reference', 20)->unique();
            $table->decimal('amount', 18, 2);
            $table->string('currency', 3)->default('TZS');
            $table->string('phone', 20)->nullable();
            $table->string('channel', 30)->nullable();
            $table->string('status', 20)->default('Pending')->comment('Pending, Processing, Success, Failed');
            $table->string('clickpesa_id', 64)->nullable();
            $table->text('message')->nullable();
            $table->json('payload')->nullable();
            $table->unsignedBigInteger('initiated_by')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clickpesa_transactions');
    }
};