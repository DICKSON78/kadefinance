<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['loan_products', 'loans'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('pay_order', 60)->nullable();
                $table->string('pay_order_late', 60)->nullable();
                $table->boolean('pays_oldest_first')->default(false);
                $table->unsignedSmallInteger('penalty_grace_days')->default(0);
                $table->unsignedInteger('round_to')->default(0);
                $table->string('day_count', 20)->default('periods');
                $table->boolean('broken_interest')->default(true);
                $table->decimal('prepay_pct', 6, 2)->default(0);
                $table->decimal('down_payment_pct', 6, 2)->default(0);
                $table->decimal('deposit_pct', 6, 2)->default(0);
            });
        }
        Schema::table('loans', function (Blueprint $table) {
            $table->decimal('security_deposit', 18, 2)->default(0);
            $table->date('first_due_on')->nullable();
            $table->date('frozen_on')->nullable();
            $table->string('freeze_reason')->nullable();
        });
        Schema::table('client_refunds', fn (Blueprint $table) => $table->boolean('from_deposit')->default(false));

        // A change to a running loan that is neither a payment nor a pause. It takes its place among them and can be taken back.
        Schema::create('loan_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('part', 20)->nullable();
            $table->date('happened_on');
            $table->decimal('amount', 18, 2)->default(0);
            $table->decimal('principal_change', 18, 2)->default(0);
            $table->unsignedSmallInteger('installments')->nullable();
            $table->boolean('distress')->default(false);
            $table->string('payment_method', 30)->nullable();
            $table->foreignId('loan_repayment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason');
            $table->unsignedInteger('sequence')->default(0);
            $table->json('state_before')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['loan_id', 'sequence']);
        });

        // Parts of a loan that is not paid out at once.
        Schema::create('loan_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->date('planned_on');
            $table->decimal('amount', 18, 2);
            $table->string('condition')->nullable();
            $table->date('paid_on')->nullable();
            $table->foreignId('loan_adjustment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('standing_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('savings_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('to_account_id')->nullable()->constrained('savings_accounts')->cascadeOnDelete();
            $table->decimal('amount', 18, 2)->nullable();
            $table->string('every', 10)->default('due');
            $table->date('next_on');
            $table->date('ends_on')->nullable();
            $table->date('last_on')->nullable();
            $table->string('last_result')->nullable();
            $table->boolean('last_failed')->default(false);
            $table->timestamp('stopped_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['stopped_at', 'next_on']);
        });

        Schema::create('loan_cheques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->string('cheque_no', 50);
            $table->string('bank', 100);
            $table->decimal('amount', 18, 2);
            $table->date('dated');
            $table->string('status', 20)->default('Held');
            $table->date('banked_on')->nullable();
            $table->date('settled_on')->nullable();
            $table->foreignId('loan_repayment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'bank', 'cheque_no']);
        });
    }

    public function down(): void
    {
        foreach (['loan_cheques', 'standing_orders', 'holidays', 'loan_payouts', 'loan_adjustments'] as $name) {
            Schema::dropIfExists($name);
        }
        $rules = ['pay_order', 'pay_order_late', 'pays_oldest_first', 'penalty_grace_days', 'round_to', 'day_count', 'broken_interest', 'prepay_pct', 'down_payment_pct', 'deposit_pct'];
        Schema::table('client_refunds', fn (Blueprint $table) => $table->dropColumn('from_deposit'));
        Schema::table('loans', fn (Blueprint $table) => $table->dropColumn([...$rules, 'security_deposit', 'first_due_on', 'frozen_on', 'freeze_reason']));
        Schema::table('loan_products', fn (Blueprint $table) => $table->dropColumn($rules));
    }
};
