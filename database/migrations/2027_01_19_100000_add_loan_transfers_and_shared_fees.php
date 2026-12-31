<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('funding_partners', fn (Blueprint $table) => $table->decimal('fee_percent', 5, 2)->default(0)->comment('Of the fees and late charges on its part, what the partner gets'));
        Schema::table('loans', fn (Blueprint $table) => $table->decimal('partner_fee_share', 5, 2)->default(0));
        Schema::table('loan_repayments', fn (Blueprint $table) => $table->decimal('partner_fees', 18, 2)->default(0));

        Schema::create('loan_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->restrictOnDelete();
            $table->foreignId('funding_partner_id')->constrained()->restrictOnDelete();
            $table->string('status', 12)->default('Waiting');
            $table->decimal('share_percent', 5, 2);
            $table->decimal('interest_percent', 5, 2);
            $table->decimal('fee_percent', 5, 2);
            $table->date('sells_on');
            $table->decimal('price_percent', 7, 3);
            $table->decimal('principal', 18, 2)->nullable()->comment('Our principal that went to the buyer');
            $table->decimal('price', 18, 2)->nullable();
            $table->foreignId('sale_adjustment_id')->nullable()->constrained('loan_adjustments')->restrictOnDelete();
            $table->date('returns_on')->nullable();
            $table->decimal('return_price_percent', 7, 3)->nullable();
            $table->decimal('return_principal', 18, 2)->nullable();
            $table->decimal('return_price', 18, 2)->nullable();
            $table->foreignId('return_adjustment_id')->nullable()->constrained('loan_adjustments')->restrictOnDelete();
            $table->string('note')->nullable()->comment('Why it did not go through');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'sells_on']);
            $table->index(['funding_partner_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_transfers');
        Schema::table('loan_repayments', fn (Blueprint $table) => $table->dropColumn('partner_fees'));
        Schema::table('loans', fn (Blueprint $table) => $table->dropColumn('partner_fee_share'));
        Schema::table('funding_partners', fn (Blueprint $table) => $table->dropColumn('fee_percent'));
    }
};
