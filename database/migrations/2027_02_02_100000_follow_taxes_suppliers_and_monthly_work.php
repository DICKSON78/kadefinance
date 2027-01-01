<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sellers of goods for borrowers and suppliers of the office are kept in one list.
        Schema::table('vendors', function (Blueprint $table) {
            $table->boolean('for_loans')->default(true)->after('name');
            $table->string('vrn', 20)->nullable()->after('tin');
            $table->string('withholding', 20)->nullable()->after('vrn');
        });

        $cost = function (Blueprint $table): void {
            $table->string('tin', 20)->nullable();
            $table->string('receipt_no', 60)->nullable();
            $table->decimal('vat', 18, 2)->default(0);
            $table->boolean('vat_claimed')->default(false);
            $table->string('withholding', 20)->nullable();
            $table->decimal('withholding_rate', 5, 2)->default(0);
            $table->string('vat_kept', 10)->nullable();
            $table->decimal('vat_kept_rate', 5, 2)->default(0);
            $table->unsignedSmallInteger('spread_months')->default(1);
            $table->unsignedBigInteger('recurring_entry_id')->nullable();
        };
        Schema::table('expenses', function (Blueprint $table) use ($cost) {
            $table->foreignId('vendor_id')->nullable()->constrained()->restrictOnDelete();
            $cost($table);
            $table->decimal('tax_withheld', 18, 2)->default(0);
            $table->decimal('vat_withheld', 18, 2)->default(0);
        });
        Schema::table('supplier_bills', $cost);
        Schema::table('supplier_payments', function (Blueprint $table) {
            $table->decimal('tax_withheld', 18, 2)->default(0);
            $table->decimal('vat_withheld', 18, 2)->default(0);
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason')->nullable();
        });

        Schema::create('tax_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('tax', 20);
            $table->string('period', 10);
            $table->decimal('amount', 18, 2);
            $table->decimal('input_used', 18, 2)->default(0);
            $table->string('payment_method', 20);
            $table->string('reference', 100)->nullable();
            $table->date('paid_on');
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'tax', 'period']);
        });

        // Tax kept back from people we pay, one row for each payment.
        Schema::create('withheld_taxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('tax', 20);
            $table->string('kind', 20);
            $table->string('source', 30);
            $table->unsignedBigInteger('source_id');
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payee');
            $table->string('tin', 20)->nullable();
            $table->string('what_for')->nullable();
            $table->decimal('base', 18, 2);
            $table->decimal('rate', 5, 2);
            $table->decimal('amount', 18, 2);
            $table->date('withheld_on');
            $table->foreignId('tax_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['source', 'source_id']);
            $table->index(['institution_id', 'tax', 'withheld_on']);
        });

        Schema::create('income_tax_years', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('estimate', 18, 2)->nullable();
            $table->json('adjustments')->nullable();
            $table->decimal('allowance', 18, 2)->nullable();
            $table->decimal('losses_used', 18, 2)->default(0);
            $table->decimal('taxable', 18, 2)->nullable();
            $table->date('filed_on')->nullable();
            $table->string('reference', 100)->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'year']);
        });

        // Paid now, a cost of the months it covers.
        Schema::create('prepaid_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('coa_id')->constrained()->restrictOnDelete();
            $table->string('source', 30);
            $table->unsignedBigInteger('source_id');
            $table->string('name');
            $table->decimal('amount', 18, 2);
            $table->unsignedSmallInteger('months');
            $table->date('starts_on');
            $table->timestamp('stopped_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['source', 'source_id']);
        });
        Schema::create('prepaid_releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prepaid_cost_id')->constrained()->cascadeOnDelete();
            $table->string('month', 7);
            $table->decimal('amount', 18, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['prepaid_cost_id', 'month']);
        });

        Schema::create('recurring_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10);
            $table->string('name');
            $table->unsignedTinyInteger('every_months')->default(1);
            $table->date('starts_on');
            $table->unsignedInteger('times_done')->default(0);
            $table->date('ends_on')->nullable();
            $table->json('data');
            $table->boolean('is_active')->default(true);
            $table->string('problem')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->foreignId('coa_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('accumulated_coa_id')->nullable()->constrained('coas')->restrictOnDelete();
        });

        // Branch 0 is the institution as a whole.
        Schema::table('budgets', function (Blueprint $table) {
            $table->unsignedBigInteger('branch_id')->default(0);
            $table->json('months')->nullable();
            $table->unique(['institution_id', 'coa_id', 'year', 'branch_id'], 'budgets_one_per_branch');
        });
        Schema::table('budgets', fn (Blueprint $table) => $table->dropUnique(['institution_id', 'coa_id', 'year']));

        // A petty cash box is kept by one person and filled up to its limit.
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->decimal('float_limit', 18, 2)->nullable();
            $table->foreignId('keeper_id')->nullable()->constrained('users')->nullOnDelete();
        });

        foreach (DB::table('supplier_bills')->whereNull('vendor_id')->distinct()->get(['institution_id', 'supplier']) as $row) {
            $same = ['institution_id' => $row->institution_id, 'name' => $row->supplier];
            $id = DB::table('vendors')->where($same)->value('id')
                ?? DB::table('vendors')->insertGetId($same + ['for_loans' => false, 'payout_method' => 'Cash', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('supplier_bills')->where('institution_id', $row->institution_id)->where('supplier', $row->supplier)->whereNull('vendor_id')->update(['vendor_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('keeper_id');
            $table->dropColumn('float_limit');
        });
        DB::table('budgets')->where('branch_id', '!=', 0)->delete();
        Schema::table('budgets', fn (Blueprint $table) => $table->unique(['institution_id', 'coa_id', 'year']));
        Schema::table('budgets', function (Blueprint $table) {
            $table->dropUnique('budgets_one_per_branch');
            $table->dropColumn(['branch_id', 'months']);
        });
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coa_id');
            $table->dropConstrainedForeignId('accumulated_coa_id');
        });
        foreach (['recurring_entries', 'prepaid_releases', 'prepaid_costs', 'income_tax_years', 'withheld_taxes', 'tax_payments'] as $table) {
            Schema::dropIfExists($table);
        }
        $cost = ['tin', 'receipt_no', 'vat', 'vat_claimed', 'withholding', 'withholding_rate', 'vat_kept', 'vat_kept_rate', 'spread_months', 'recurring_entry_id'];
        Schema::table('supplier_payments', fn (Blueprint $table) => $table->dropColumn(['tax_withheld', 'vat_withheld', 'reversed_at', 'reversal_reason']));
        Schema::table('supplier_bills', fn (Blueprint $table) => $table->dropColumn($cost));
        Schema::table('expenses', fn (Blueprint $table) => $table->dropConstrainedForeignId('vendor_id'));
        Schema::table('expenses', fn (Blueprint $table) => $table->dropColumn([...$cost, 'tax_withheld', 'vat_withheld']));
        Schema::table('vendors', fn (Blueprint $table) => $table->dropColumn(['for_loans', 'vrn', 'withholding']));
    }
};
