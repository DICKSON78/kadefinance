<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', fn (Blueprint $table) => $table->decimal('loan_limit', 18, 2)->nullable()->comment('The most this borrower may owe at once; empty follows the institution'));

        Schema::table('loan_products', function (Blueprint $table): void {
            $table->decimal('min_cover', 6, 2)->default(0)->comment('What collateral must be worth, in % of the principal');
            $table->decimal('own_savings_pct', 5, 2)->default(0)->comment('Savings of the borrower held, in % of the loan');
            $table->decimal('guaranteed_pct', 5, 2)->default(0)->comment('Savings of borrower and guarantors held together, in % of the loan');
            $table->unsignedSmallInteger('cooling_days')->default(0)->comment('Days between one loan and the next on this product');
            $table->boolean('is_only_loan')->default(false)->comment('Not given beside another running loan');
            $table->json('cycle_limits')->nullable()->comment('Largest first loan, second loan and so on');
        });
        // A running loan keeps the cover it was given under.
        Schema::table('loans', fn (Blueprint $table) => $table->decimal('min_cover', 6, 2)->default(0));

        Schema::table('collaterals', function (Blueprint $table): void {
            $table->date('sold_on')->nullable();
        });
        // Other loans of the borrower that the same item secures. The first loan stays on the item itself.
        Schema::create('collateral_loans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('collateral_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['collateral_id', 'loan_id']);
        });
        Schema::create('collateral_valuations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('collateral_id')->constrained()->cascadeOnDelete();
            $table->decimal('value', 18, 2);
            $table->date('valued_on');
            $table->string('valued_by')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('collateral_shortfalls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 18, 2);
            $table->date('found_on');
            $table->date('cure_by');
            $table->date('cured_on')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'cured_on']);
        });
        Schema::create('collateral_sales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('collateral_id')->constrained()->restrictOnDelete();
            $table->foreignId('loan_id')->constrained()->restrictOnDelete();
            $table->date('sold_on');
            $table->decimal('price', 18, 2);
            $table->decimal('costs', 18, 2)->default(0);
            $table->decimal('to_loan', 18, 2);
            $table->decimal('surplus', 18, 2)->default(0)->comment('Belongs to the borrower');
            $table->string('payment_method', 30);
            $table->string('buyer')->nullable();
            $table->string('reason');
            $table->foreignId('loan_repayment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('loan_recovery_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason')->nullable();
            $table->timestamps();
        });

        // Savings that stand behind a loan, of the borrower or of a guarantor.
        Schema::create('loan_guarantees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('savings_account_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->timestamp('released_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('savings_transactions', fn (Blueprint $table) => $table->foreignId('loan_guarantee_id')->nullable()->constrained()->nullOnDelete());
        Schema::table('loan_recoveries', fn (Blueprint $table) => $table->foreignId('savings_transaction_id')->nullable()->constrained()->nullOnDelete());

        // Money above what a borrower owed, given back.
        Schema::create('client_refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->date('paid_on');
            $table->string('payment_method', 30);
            $table->string('reference')->nullable();
            $table->foreignId('savings_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_refunds');
        Schema::table('loan_recoveries', fn (Blueprint $table) => $table->dropConstrainedForeignId('savings_transaction_id'));
        Schema::table('savings_transactions', fn (Blueprint $table) => $table->dropConstrainedForeignId('loan_guarantee_id'));
        Schema::dropIfExists('loan_guarantees');
        Schema::dropIfExists('collateral_sales');
        Schema::dropIfExists('collateral_shortfalls');
        Schema::dropIfExists('collateral_valuations');
        Schema::dropIfExists('collateral_loans');
        Schema::table('collaterals', fn (Blueprint $table) => $table->dropColumn('sold_on'));
        Schema::table('loans', fn (Blueprint $table) => $table->dropColumn('min_cover'));
        Schema::table('loan_products', fn (Blueprint $table) => $table->dropColumn(['min_cover', 'own_savings_pct', 'guaranteed_pct', 'cooling_days', 'is_only_loan', 'cycle_limits']));
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('loan_limit'));
    }
};
