<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('share_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedBigInteger('total_shares');
            $table->unsignedInteger('min_shares')->default(1);
            $table->unsignedInteger('max_shares')->nullable();
            $table->unsignedInteger('lock_days')->default(0);
            $table->unsignedInteger('dividend_days')->default(0);
            $table->boolean('dividends_for_inactive')->default(false);
            $table->boolean('keep_while_loan')->default(true);
            $table->decimal('buy_fee_pct', 6, 3)->default(0);
            $table->decimal('sell_fee_pct', 6, 3)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['institution_id', 'name']);
        });
        Schema::create('share_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('share_product_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->decimal('price', 15, 2);
            $table->timestamps();
            $table->unique(['share_product_id', 'starts_on']);
        });
        Schema::create('share_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('account_no')->unique();
            $table->foreignId('share_product_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('savings_account_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('shares')->default(0);
            // What the member paid for the shares still held.
            $table->decimal('paid_in', 15, 2)->default(0);
            $table->timestamps();
            $table->unique(['share_product_id', 'client_id']);
        });
        Schema::create('share_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('share_account_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->unsignedBigInteger('shares');
            $table->decimal('price', 15, 2);
            $table->decimal('amount', 15, 2);
            $table->decimal('capital', 15, 2);
            $table->decimal('fee', 15, 2)->default(0);
            $table->string('payment_method', 20);
            $table->date('moved_on');
            $table->foreignId('savings_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reversal_reason')->nullable();
            $table->timestamps();
            $table->index(['share_account_id', 'moved_on']);
        });
        Schema::create('dividends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('share_product_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('amount', 15, 2);
            $table->decimal('tax_pct', 5, 2)->default(0);
            $table->string('status', 10)->default('Draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('approved_on')->nullable();
            $table->timestamps();
        });
        Schema::create('dividend_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dividend_id')->constrained()->cascadeOnDelete();
            $table->foreignId('share_account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('share_days');
            $table->decimal('amount', 15, 2);
            $table->decimal('tax', 15, 2)->default(0);
            $table->date('paid_on')->nullable();
            $table->string('payment_method', 20)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['dividend_id', 'share_account_id']);
        });
    }

    public function down(): void
    {
        foreach (['dividend_lines', 'dividends', 'share_movements', 'share_accounts', 'share_prices', 'share_products'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
