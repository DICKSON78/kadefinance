<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A rate that many loans follow, and what it is from each day on.
        Schema::create('base_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('base_rate_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('base_rate_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->decimal('rate', 8, 4);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['base_rate_id', 'starts_on']);
        });
        foreach (['loan_products', 'loans'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('base_rate_id')->nullable()->constrained()->nullOnDelete();
                $table->decimal('rate_margin', 8, 4)->default(0);
                $table->decimal('installment_fee', 18, 2)->default(0);
                $table->decimal('installment_fee_pct', 6, 2)->default(0);
            });
        }
        Schema::table('loan_adjustments', fn (Blueprint $table) => $table->decimal('rate', 8, 4)->nullable());

        // Interest that grows with the time and the amount of a deposit.
        Schema::create('rate_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('savings_product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('from_days')->default(0);
            $table->decimal('from_amount', 18, 2)->default(0);
            $table->decimal('rate', 8, 4);
            $table->timestamps();
        });
        Schema::table('savings_products', function (Blueprint $table) {
            $table->unsignedInteger('min_days')->nullable();
            $table->unsignedInteger('max_days')->nullable();
            $table->string('compounding', 10)->default('none');
            $table->decimal('early_cut', 6, 2)->default(0);
            $table->string('early_rate', 10)->default('agreed');
            $table->boolean('posts_itself')->default(false);
            $table->decimal('overdraft_max', 18, 2)->default(0);
            $table->decimal('overdraft_rate', 8, 4)->default(0);
            $table->unsignedInteger('dormant_days')->nullable();
            $table->unsignedInteger('unclaimed_days')->nullable();
        });
        Schema::table('savings_accounts', function (Blueprint $table) {
            $table->decimal('overdraft_limit', 18, 2)->default(0);
            $table->foreignId('interest_to_id')->nullable()->constrained('savings_accounts')->nullOnDelete();
            $table->decimal('unclaimed_amount', 18, 2)->default(0);
            $table->date('unclaimed_on')->nullable();
        });
        foreach (['fixed_deposits', 'recurring_deposits'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('savings_account_id')->nullable()->constrained()->nullOnDelete();
                $table->string('at_maturity', 20)->default('wait');
                $table->string('compounding', 10)->default('none');
                $table->decimal('early_cut', 6, 2)->nullable();
                $table->string('early_rate', 10)->default('agreed');
                $table->decimal('tax_withheld', 18, 2)->default(0);
                $table->string('paid_into', 30)->nullable();
            });
        }
        Schema::table('fixed_deposits', function (Blueprint $table) {
            $table->string('payment_method', 30)->default('Cash');
            $table->string('interest_every', 10)->default('end');
            $table->decimal('interest_paid_out', 18, 2)->default(0);
            $table->date('interest_paid_until')->nullable();
        });
        DB::table('fixed_deposits')->where('auto_renewal', true)->update(['at_maturity' => 'renew']);
        Schema::table('recurring_deposits', function (Blueprint $table) {
            $table->boolean('auto_pay')->default(false);
            $table->decimal('early_close_penalty', 18, 2)->default(0);
        });
        Schema::table('recurring_deposit_installments', fn (Blueprint $table) => $table->string('payment_method', 30)->nullable());

        // Tax kept back from interest, waiting to be handed to the revenue authority.
        Schema::table('clients', fn (Blueprint $table) => $table->boolean('is_tax_exempt')->default(false));
        Schema::create('interest_tax_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('month', 7);
            $table->decimal('amount', 18, 2);
            $table->string('payment_method', 30);
            $table->string('reference')->nullable();
            $table->date('paid_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('interest_taxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('source', 30);
            $table->unsignedBigInteger('source_id');
            $table->string('record_no', 50);
            $table->date('withheld_on');
            $table->decimal('interest', 18, 2);
            $table->decimal('rate', 6, 2);
            $table->decimal('tax', 18, 2);
            $table->foreignId('interest_tax_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'withheld_on']);
        });

        Schema::table('charges', function (Blueprint $table) {
            $table->foreignId('savings_product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('due_day')->nullable();
            $table->unsignedTinyInteger('due_month')->nullable();
        });
        Schema::table('charge_applications', function (Blueprint $table) {
            $table->string('period', 12)->nullable();
            $table->date('due_on')->nullable();
            $table->string('waive_reason')->nullable();
            $table->foreignId('waived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unique(['charge_id', 'reference_type', 'reference_id', 'period'], 'charge_applications_once_a_period');
        });
    }

    public function down(): void
    {
        Schema::table('charge_applications', function (Blueprint $table) {
            $table->index('charge_id');
            $table->dropUnique('charge_applications_once_a_period');
            $table->dropConstrainedForeignId('waived_by');
            $table->dropColumn(['period', 'due_on', 'waive_reason']);
        });
        Schema::table('charges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('savings_product_id');
            $table->dropColumn(['due_day', 'due_month']);
        });
        Schema::dropIfExists('interest_taxes');
        Schema::dropIfExists('interest_tax_payments');
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('is_tax_exempt'));
        Schema::table('recurring_deposit_installments', fn (Blueprint $table) => $table->dropColumn('payment_method'));
        Schema::table('recurring_deposits', fn (Blueprint $table) => $table->dropColumn(['auto_pay', 'early_close_penalty']));
        Schema::table('fixed_deposits', fn (Blueprint $table) => $table->dropColumn(['payment_method', 'interest_every', 'interest_paid_out', 'interest_paid_until']));
        foreach (['fixed_deposits', 'recurring_deposits'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('savings_account_id');
                $table->dropColumn(['at_maturity', 'compounding', 'early_cut', 'early_rate', 'tax_withheld', 'paid_into']);
            });
        }
        Schema::table('savings_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('interest_to_id');
            $table->dropColumn(['overdraft_limit', 'unclaimed_amount', 'unclaimed_on']);
        });
        Schema::table('savings_products', fn (Blueprint $table) => $table->dropColumn(['min_days', 'max_days', 'compounding', 'early_cut', 'early_rate', 'posts_itself', 'overdraft_max', 'overdraft_rate', 'dormant_days', 'unclaimed_days']));
        Schema::dropIfExists('rate_steps');
        Schema::table('loan_adjustments', fn (Blueprint $table) => $table->dropColumn('rate'));
        foreach (['loan_products', 'loans'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('base_rate_id');
                $table->dropColumn(['rate_margin', 'installment_fee', 'installment_fee_pct']);
            });
        }
        Schema::dropIfExists('base_rate_values');
        Schema::dropIfExists('base_rates');
    }
};
