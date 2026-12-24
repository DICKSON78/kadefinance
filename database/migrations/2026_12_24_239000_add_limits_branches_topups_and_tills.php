<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loan_products', function (Blueprint $table) {
            $table->decimal('max_installment_share', 5, 2)->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->decimal('approval_limit', 18, 2)->nullable();
            $table->boolean('branch_only')->default(false);
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->string('approval_note')->nullable();
            $table->foreignId('refinances_loan_id')->nullable()->constrained('loans')->nullOnDelete();
            $table->decimal('refinanced_amount', 18, 2)->default(0);
        });

        Schema::create('till_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('opened_at');
            $table->decimal('opening_amount', 18, 2);
            // Every journal after this one and up to the last belongs to the session.
            $table->unsignedBigInteger('after_journal_id')->default(0);
            $table->unsignedBigInteger('last_journal_id')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->decimal('expected_amount', 18, 2)->nullable();
            $table->decimal('counted_amount', 18, 2)->nullable();
            $table->decimal('difference', 18, 2)->nullable();
            $table->string('note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'user_id', 'closed_at']);
        });

        Schema::create('statutory_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('payroll_month', 7);
            $table->string('body', 20);
            $table->decimal('amount', 18, 2);
            // What was paid of each contribution, so that a salary approved later still shows as due.
            $table->json('amounts');
            $table->date('paid_on');
            $table->string('payment_method', 20);
            $table->string('reference_no', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'payroll_month', 'body']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statutory_payments');
        Schema::dropIfExists('till_sessions');
        Schema::table('loans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refinances_loan_id');
            $table->dropColumn(['approval_note', 'refinanced_amount']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['approval_limit', 'branch_only']));
        Schema::table('loan_products', fn (Blueprint $table) => $table->dropColumn('max_installment_share'));
    }
};
