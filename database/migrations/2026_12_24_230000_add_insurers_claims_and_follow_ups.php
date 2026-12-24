<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insurers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('name');
            $table->string('policy_no')->nullable();
            $table->string('covers')->nullable();
            $table->decimal('commission_pct', 5, 2)->default(0)->comment('Part of the fee the institution keeps');
            $table->string('contact_person')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('insurer_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('insurer_id')->constrained('insurers')->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->date('paid_on');
            $table->string('payment_method');
            $table->string('reference')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('insurance_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('claim_no');
            $table->foreignId('loan_id')->constrained('loans')->cascadeOnDelete();
            $table->foreignId('insurer_id')->nullable()->constrained('insurers')->restrictOnDelete();
            $table->string('event');
            $table->date('event_date');
            $table->text('details')->nullable();
            $table->decimal('amount_claimed', 18, 2);
            $table->decimal('amount_paid', 18, 2)->nullable();
            $table->string('status')->default('Submitted')->index();
            $table->string('decision_note', 500)->nullable();
            $table->date('decided_on')->nullable();
            $table->date('paid_on')->nullable();
            $table->foreignId('repayment_id')->nullable()->constrained('loan_repayments')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'claim_no']);
        });

        Schema::table('loan_products', function (Blueprint $table) {
            $table->foreignId('insurer_id')->nullable()->constrained('insurers')->nullOnDelete();
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->decimal('other_fees', 18, 2)->default(0)->comment('Charges deducted at payout');
            $table->foreignId('insurer_id')->nullable()->constrained('insurers')->nullOnDelete();
            $table->decimal('insurance_premium', 18, 2)->default(0)->comment('Part of the insurance fee owed to the insurer');
        });

        Schema::table('charge_applications', function (Blueprint $table) {
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->cascadeOnDelete();
            $table->string('payment_method')->nullable();
        });

        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->string('payment_method')->nullable();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->string('payee')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason')->nullable();
        });

        // Only payout charges were ever meant to be automatic; the other timings never had any effect.
        DB::table('charges')->where('collection_type', '!=', 'disbursement')->update(['collection_type' => 'on_request']);
    }

    public function down(): void
    {
        Schema::table('expenses', fn (Blueprint $table) => $table->dropColumn(['payee', 'reversed_at', 'reversal_reason']));
        Schema::table('savings_transactions', fn (Blueprint $table) => $table->dropColumn('payment_method'));
        Schema::table('charge_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('institution_id');
            $table->dropColumn('payment_method');
        });
        Schema::table('loans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('insurer_id');
            $table->dropColumn(['other_fees', 'insurance_premium']);
        });
        Schema::table('loan_products', fn (Blueprint $table) => $table->dropConstrainedForeignId('insurer_id'));
        Schema::dropIfExists('insurance_claims');
        Schema::dropIfExists('insurer_payments');
        Schema::dropIfExists('insurers');
    }
};
