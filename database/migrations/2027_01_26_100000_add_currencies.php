<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The books stay in shillings. A rate says how many shillings one unit of another currency is worth from a day on.
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('currency', 3);
            $table->decimal('rate', 18, 6);
            $table->date('starts_on');
            // What the change of the rate did to our books.
            $table->decimal('gain', 18, 2)->default(0);
            // Where it was read, and of which day; empty when somebody wrote it.
            $table->string('source', 60)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'currency', 'starts_on']);
        });
        Schema::table('loan_products', function (Blueprint $table) {
            $table->string('currency', 3)->default('TZS');
        });
        Schema::table('loans', function (Blueprint $table) {
            $table->string('currency', 3)->default('TZS')->index();
            // The rate that the shillings on this loan were worked out with.
            $table->decimal('fx_rate', 18, 6)->default(1);
        });
        Schema::table('loan_adjustments', function (Blueprint $table) {
            $table->decimal('fx_rate', 18, 6)->nullable();
        });
        Schema::table('loan_payouts', function (Blueprint $table) {
            $table->decimal('fx_rate', 18, 6)->nullable();
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->decimal('fx_rate', 18, 6)->nullable();
        });
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->string('currency', 3)->default('TZS');
        });
        Schema::table('journal_entry_lines', function (Blueprint $table) {
            // On an account of another currency: what moved in that currency, money in above zero.
            $table->decimal('fx_amount', 18, 2)->nullable();
        });
        Schema::table('money_moves', function (Blueprint $table) {
            $table->decimal('fx_amount', 18, 2)->nullable();
        });
    }

    public function down(): void
    {
        foreach (['money_moves' => ['fx_amount'], 'journal_entry_lines' => ['fx_amount'], 'bank_accounts' => ['currency'], 'loan_repayments' => ['fx_rate'], 'loan_payouts' => ['fx_rate'], 'loan_adjustments' => ['fx_rate'], 'loan_products' => ['currency']] as $name => $columns) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn($columns));
        }
        Schema::table('loans', function (Blueprint $table) {
            $table->dropIndex(['currency']);
            $table->dropColumn(['currency', 'fx_rate']);
        });
        Schema::dropIfExists('exchange_rates');
    }
};
