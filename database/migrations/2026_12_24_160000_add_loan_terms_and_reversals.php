<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Loans keep the terms they were agreed on, so editing a product no longer changes
 * existing contracts. Repayments keep what is needed to reverse them, installments
 * keep penalties as they accrue, and deposits record the interest paid out.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A flat penalty is an amount in shillings and did not fit decimal(8,4).
        Schema::table('loan_products', fn (Blueprint $table) => $table->decimal('penalty_rate', 18, 4)->default(0)->change());

        Schema::table('loans', function (Blueprint $table) {
            $table->string('rate_frequency')->default('monthly')->after('interest_rate');
            $table->string('interest_method')->default('declining_balance')->after('rate_frequency');
            $table->string('amortization_type')->default('equal_installments')->after('interest_method');
            $table->integer('grace_period_principal')->default(0)->after('amortization_type');
            $table->integer('grace_period_interest')->default(0)->after('grace_period_principal');
            $table->decimal('penalty_rate', 18, 4)->default(0)->after('grace_period_interest');
            $table->string('penalty_type')->default('percentage')->after('penalty_rate');
        });

        Schema::table('repayment_schedules', function (Blueprint $table) {
            $table->date('penalty_accrued_to')->nullable();
        });

        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->json('state_before')->nullable();
            $table->timestamp('reversed_at')->nullable()->index();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reversal_reason')->nullable();
        });

        Schema::table('fixed_deposits', function (Blueprint $table) {
            $table->decimal('interest_paid', 18, 2)->default(0);
            $table->foreignId('renewed_from_id')->nullable()->constrained('fixed_deposits')->nullOnDelete();
        });
        Schema::table('recurring_deposits', function (Blueprint $table) {
            $table->decimal('interest_paid', 18, 2)->default(0);
        });

        $this->copyProductTermsToLoans();
        $this->prepareInstallments();
        $this->addCollateralTypes();
    }

    public function down(): void
    {
        Schema::table('recurring_deposits', fn (Blueprint $table) => $table->dropColumn('interest_paid'));
        Schema::table('fixed_deposits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('renewed_from_id');
            $table->dropColumn('interest_paid');
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reversed_by');
            $table->dropIndex(['reversed_at']);
            $table->dropColumn(['state_before', 'reversed_at', 'reversal_reason']);
        });
        Schema::table('repayment_schedules', fn (Blueprint $table) => $table->dropColumn('penalty_accrued_to'));
        Schema::table('loans', fn (Blueprint $table) => $table->dropColumn([
            'rate_frequency', 'interest_method', 'amortization_type',
            'grace_period_principal', 'grace_period_interest', 'penalty_rate', 'penalty_type',
        ]));
    }

    private function copyProductTermsToLoans(): void
    {
        $products = DB::table('loan_products')->get([
            'id', 'rate_frequency', 'interest_method', 'amortization_type',
            'grace_period_principal', 'grace_period_interest', 'penalty_rate', 'penalty_type',
        ]);

        foreach ($products as $product) {
            DB::table('loans')->where('product_id', $product->id)
                ->update(collect((array) $product)->except('id')->all());
        }
    }

    /**
     * start_date now marks where an installment's interest starts to accrue. It used to
     * hold the disbursement date on every row. Penalties already paid count as accrued.
     */
    private function prepareInstallments(): void
    {
        DB::table('loans')->orderBy('id')->select('id')->chunkById(200, function ($loans) {
            foreach ($loans as $loan) {
                $previousDue = null;
                $lastPenaltyPaid = DB::table('loan_repayments')->where('loan_id', $loan->id)->where('penalty', '>', 0)->max('payment_date');

                foreach (DB::table('repayment_schedules')->where('loan_id', $loan->id)->orderBy('installment_no')->get() as $row) {
                    $changes = [];
                    if ($previousDue && $row->start_date && $previousDue > $row->start_date) {
                        $changes['start_date'] = $previousDue;
                    }
                    if ($row->paid_penalty > 0) {
                        $changes += ['penalty' => $row->paid_penalty, 'penalty_accrued_to' => $lastPenaltyPaid];
                    }
                    if ($changes !== []) {
                        DB::table('repayment_schedules')->where('id', $row->id)->update($changes);
                    }
                    $previousDue = $row->due_date;
                }
            }
        });
    }

    private function addCollateralTypes(): void
    {
        $types = ['LAND' => 'Land / House', 'VEHICLE' => 'Motor Vehicle', 'BUSINESS' => 'Business Assets', 'HOUSEHOLD' => 'Household Items', 'CASH' => 'Cash Deposit', 'OTHER' => 'Other'];

        foreach ($types as $code => $name) {
            if (! DB::table('collateral_types')->where('code', $code)->exists()) {
                DB::table('collateral_types')->insert(['code' => $code, 'name' => $name, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }
};
