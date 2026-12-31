<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('savings_product_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('savings_product_id')->constrained()->cascadeOnDelete();
            $table->date('from_date');
            $table->decimal('interest_rate', 8, 4)->default(0);
            $table->decimal('overdraft_rate', 8, 4)->default(0);
            $table->unsignedInteger('told')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['savings_product_id', 'from_date']);
        });
        Schema::create('savings_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('savings_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 20);
            $table->string('full_name');
            $table->string('relationship')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('id_number', 60)->nullable();
            $table->boolean('may_sign')->default(true);
            $table->timestamps();
        });
        Schema::table('savings_products', function (Blueprint $table) {
            $table->boolean('is_compulsory')->default(false);
            $table->foreignId('kept_in_id')->nullable()->constrained('bank_accounts')->nullOnDelete();
            $table->unsignedSmallInteger('grace_days')->default(0);
            $table->decimal('missed_fee', 18, 2)->default(0);
        });
        Schema::table('savings_accounts', function (Blueprint $table) {
            $table->string('kind', 20)->default('single');
            $table->string('title')->nullable();
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('signs_needed')->default(1);
            $table->date('inactive_since')->nullable();
            $table->date('woken_on')->nullable();
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->string('payer_reference', 100)->nullable()->index();
            $table->foreignId('interest_posting_id')->nullable()->constrained()->nullOnDelete();
            $table->json('signed_by')->nullable();
        });
        Schema::table('interest_postings', function (Blueprint $table) {
            $table->timestamp('undone_at')->nullable();
            $table->foreignId('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason')->nullable();
        });
        Schema::table('charge_applications', function (Blueprint $table) {
            $table->foreignId('savings_transaction_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('fixed_deposits', function (Blueprint $table) {
            $table->string('payer_reference', 100)->nullable()->index();
            $table->string('paid_reference', 100)->nullable()->index();
            $table->string('cancel_reason')->nullable();
            $table->date('told_on')->nullable();
        });
        Schema::table('recurring_deposits', function (Blueprint $table) {
            $table->string('paid_reference', 100)->nullable()->index();
            $table->string('cancel_reason')->nullable();
            $table->unsignedSmallInteger('grace_days')->default(0);
            $table->decimal('missed_fee', 18, 2)->default(0);
            $table->date('told_on')->nullable();
        });
        Schema::table('recurring_deposit_installments', function (Blueprint $table) {
            $table->string('payer_reference', 100)->nullable()->index();
            $table->decimal('late_fee', 18, 2)->default(0);
            $table->date('told_on')->nullable();
        });
        Schema::table('clients', function (Blueprint $table) {
            $table->date('died_on')->nullable();
            $table->string('death_certificate_no', 100)->nullable();
            $table->string('estate_letter_no', 100)->nullable();
        });
        Schema::table('family_members', function (Blueprint $table) {
            $table->decimal('heir_share', 5, 2)->default(0);
            $table->string('id_number', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('family_members', fn (Blueprint $table) => $table->dropColumn(['heir_share', 'id_number']));
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn(['died_on', 'death_certificate_no', 'estate_letter_no']));
        Schema::table('recurring_deposit_installments', function (Blueprint $table) {
            $table->dropIndex(['payer_reference']);
            $table->dropColumn(['payer_reference', 'late_fee', 'told_on']);
        });
        Schema::table('recurring_deposits', function (Blueprint $table) {
            $table->dropIndex(['paid_reference']);
            $table->dropColumn(['paid_reference', 'cancel_reason', 'grace_days', 'missed_fee', 'told_on']);
        });
        Schema::table('fixed_deposits', function (Blueprint $table) {
            $table->dropIndex(['payer_reference']);
            $table->dropIndex(['paid_reference']);
            $table->dropColumn(['payer_reference', 'paid_reference', 'cancel_reason', 'told_on']);
        });
        Schema::table('charge_applications', fn (Blueprint $table) => $table->dropConstrainedForeignId('savings_transaction_id'));
        Schema::table('interest_postings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('undone_by');
            $table->dropColumn(['undone_at', 'undo_reason']);
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('interest_posting_id');
            $table->dropIndex(['payer_reference']);
            $table->dropColumn(['payer_reference', 'signed_by']);
        });
        Schema::table('savings_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('group_id');
            $table->dropColumn(['kind', 'title', 'signs_needed', 'inactive_since', 'woken_on']);
        });
        Schema::table('savings_products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kept_in_id');
            $table->dropColumn(['is_compulsory', 'grace_days', 'missed_fee']);
        });
        Schema::dropIfExists('savings_people');
        Schema::dropIfExists('savings_product_rates');
    }
};
