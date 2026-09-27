<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->boolean('onboarding_complete')->default(false);
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->cascadeOnDelete()->comment('null = global catalog plan');
            $table->string('name');
            $table->string('code')->nullable();
            $table->decimal('monthly_price', 18, 2)->default(0);
            $table->decimal('annual_discount_pct', 5, 2)->default(0);
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->date('start_date');
            $table->date('trial_ends_at')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status')->default('Trial')->comment('Trial, Active, Expired, Cancelled');
            $table->decimal('price_per_month', 18, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('billing_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->string('invoice_no')->nullable();
            $table->string('billing_period', 7)->comment('YYYY-MM');
            $table->decimal('amount', 18, 2)->default(0);
            $table->string('status')->default('Pending')->comment('Pending, Paid, Overdue, Cancelled');
            $table->date('issued_at');
            $table->date('due_date')->nullable();
            $table->date('paid_at')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_invoices');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
        Schema::table('institutions', function (Blueprint $table) {
            $table->dropColumn('onboarding_complete');
        });
    }
};