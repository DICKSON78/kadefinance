<?php

use App\Support\ChartOfAccounts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** An insurance company's own work: customers, policies, premium, claims and reinsurance. Only adds tables and rows. */
    public function up(): void
    {
        Schema::create('ins_products', function (Blueprint $table) {
            $this->owner($table);
            $table->string('code', 20);
            $table->string('name');
            $table->string('class', 40);
            $table->decimal('rate', 9, 4)->default(0);
            $table->decimal('min_premium', 18, 2)->default(0);
            $table->unsignedSmallInteger('period_months')->default(12);
            $table->decimal('commission_rate', 7, 4)->default(0);
            $table->decimal('vat_rate', 7, 4)->default(0);
            $table->decimal('levy_rate', 7, 4)->default(0);
            $table->decimal('stamp_duty', 18, 2)->default(0);
            $table->decimal('excess_rate', 7, 4)->default(0);
            $table->decimal('excess_min', 18, 2)->default(0);
            $table->decimal('authority_limit', 18, 2)->nullable();
            $table->decimal('ibnr_rate', 7, 4)->default(0);
            $table->text('covers')->nullable();
            $table->text('exclusions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['institution_id', 'code']);
        });

        Schema::create('ins_customers', function (Blueprint $table) {
            $this->owner($table, branch: true);
            $table->string('customer_no', 30);
            $table->string('kind', 20)->default('Individual');
            $table->string('name');
            $table->string('gender', 10)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('id_type', 40)->nullable();
            $table->string('id_no', 60)->nullable();
            $table->string('tin_no', 30)->nullable();
            $table->string('occupation')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('phone', 40);
            $table->string('email')->nullable();
            foreach (['region', 'district', 'ward', 'street'] as $level) {
                $table->foreignId($level.'_id')->nullable()->constrained($level === 'region' ? 'regions' : $level.'s')->nullOnDelete();
            }
            $table->string('address')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'customer_no']);
        });

        Schema::create('ins_intermediaries', function (Blueprint $table) {
            $this->owner($table);
            $table->string('name');
            $table->string('kind', 20);
            $table->string('licence_no', 60)->nullable();
            $table->date('licence_expires_on')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->decimal('commission_rate', 7, 4)->nullable();
            $table->decimal('withholding_rate', 7, 4)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ins_reinsurers', function (Blueprint $table) {
            $this->owner($table);
            $table->string('name');
            $table->string('country', 80)->nullable();
            $table->string('rating', 30)->nullable();
            $table->string('contact_person')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ins_treaties', function (Blueprint $table) {
            $this->owner($table);
            $table->string('name');
            $table->string('kind', 20);
            $table->string('class', 40)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('ceded_rate', 7, 4)->default(0);
            $table->decimal('retention', 18, 2)->default(0);
            $table->decimal('capacity', 18, 2)->default(0);
            $table->decimal('commission_rate', 7, 4)->default(0);
            $table->decimal('premium', 18, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ins_treaty_shares', function (Blueprint $table) {
            $this->owner($table);
            $table->foreignId('treaty_id')->constrained('ins_treaties')->cascadeOnDelete();
            $table->foreignId('reinsurer_id')->constrained('ins_reinsurers')->restrictOnDelete();
            $table->decimal('share', 7, 4);
            $table->timestamps();
            $table->unique(['treaty_id', 'reinsurer_id']);
        });

        Schema::create('ins_policies', function (Blueprint $table) {
            $this->owner($table, branch: true);
            $table->string('quote_no', 30);
            $table->string('policy_no', 30)->nullable();
            $table->foreignId('product_id')->constrained('ins_products')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('ins_customers')->restrictOnDelete();
            $table->foreignId('intermediary_id')->nullable()->constrained('ins_intermediaries')->restrictOnDelete();
            $table->foreignId('renewed_from_id')->nullable()->constrained('ins_policies')->restrictOnDelete();
            $table->string('status', 20)->default('Quotation')->index();
            $table->date('starts_on');
            $table->date('ends_on')->index();
            $table->unsignedSmallInteger('months');
            $table->unsignedTinyInteger('instalments')->default(1);
            $table->decimal('sum_insured', 18, 2)->default(0);
            $table->decimal('premium', 18, 2)->default(0);
            $table->decimal('commission_rate', 7, 4)->default(0);
            $table->decimal('vat_rate', 7, 4)->default(0);
            $table->decimal('levy_rate', 7, 4)->default(0);
            $table->decimal('stamp_duty', 18, 2)->default(0);
            $table->foreignId('fac_reinsurer_id')->nullable()->constrained('ins_reinsurers')->restrictOnDelete();
            $table->decimal('fac_rate', 7, 4)->default(0);
            $table->decimal('fac_commission_rate', 7, 4)->default(0);
            $table->json('referral')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('issued_at')->nullable();
            $table->date('cancelled_on')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'quote_no']);
            $table->unique(['institution_id', 'policy_no']);
        });

        Schema::create('ins_policy_items', function (Blueprint $table) {
            $this->owner($table);
            $table->foreignId('policy_id')->constrained('ins_policies')->cascadeOnDelete();
            $table->string('description');
            $table->string('identifier', 120)->nullable();
            $table->decimal('sum_insured', 18, 2);
            $table->decimal('rate', 9, 4);
            $table->date('added_on')->nullable();
            $table->date('removed_on')->nullable();
            $table->timestamps();
        });

        Schema::create('ins_beneficiaries', function (Blueprint $table) {
            $this->owner($table);
            $table->foreignId('policy_id')->constrained('ins_policies')->cascadeOnDelete();
            $table->string('name');
            $table->string('relationship', 60);
            $table->string('phone', 40)->nullable();
            $table->decimal('share', 7, 4);
            $table->timestamps();
        });

        Schema::create('ins_transactions', function (Blueprint $table) {
            $this->owner($table, branch: true);
            $table->foreignId('policy_id')->constrained('ins_policies')->restrictOnDelete();
            $table->string('note_no', 30);
            $table->string('type', 20);
            $table->date('booked_on')->index();
            $table->date('effective_from');
            $table->date('effective_to');
            $table->decimal('sum_insured_change', 18, 2)->default(0);
            foreach (['premium', 'vat', 'levy', 'stamp_duty', 'total', 'commission'] as $column) {
                $table->decimal($column, 18, 2)->default(0);
            }
            $table->string('description', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'note_no']);
        });

        Schema::create('ins_instalments', function (Blueprint $table) {
            $this->owner($table);
            $table->foreignId('policy_id')->constrained('ins_policies')->cascadeOnDelete();
            $table->date('due_on')->index();
            $table->decimal('amount', 18, 2);
            $table->timestamps();
        });

        Schema::create('ins_receipts', function (Blueprint $table) {
            $this->owner($table, branch: true);
            $table->foreignId('policy_id')->constrained('ins_policies')->restrictOnDelete();
            $table->string('receipt_no', 30);
            $table->string('kind', 10)->default('Receipt');
            $table->date('received_on')->index();
            $table->decimal('amount', 18, 2);
            $table->string('method', 20);
            $table->string('reference', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reverse_reason')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'receipt_no']);
        });

        Schema::create('ins_claims', function (Blueprint $table) {
            $this->owner($table, branch: true);
            $table->foreignId('policy_id')->constrained('ins_policies')->restrictOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('ins_policy_items')->restrictOnDelete();
            $table->string('claim_no', 30);
            $table->string('status', 20)->default('Registered')->index();
            $table->date('loss_on')->index();
            $table->date('notified_on')->index();
            $table->string('cause');
            $table->text('description')->nullable();
            $table->string('place')->nullable();
            $table->string('claimant_name');
            $table->string('claimant_phone', 40)->nullable();
            $table->decimal('estimate', 18, 2);
            $table->date('acknowledged_on')->nullable();
            $table->date('documents_on')->nullable();
            $table->string('assessor_name')->nullable();
            $table->string('assessor_phone', 40)->nullable();
            $table->date('assessor_on')->nullable();
            $table->date('report_on')->nullable();
            $table->decimal('assessed_amount', 18, 2)->nullable();
            $table->string('report_note', 1000)->nullable();
            $table->decimal('excess', 18, 2)->default(0);
            $table->decimal('approved_amount', 18, 2)->nullable();
            $table->date('decided_on')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision_note', 1000)->nullable();
            $table->date('voucher_on')->nullable();
            $table->date('signed_on')->nullable();
            $table->date('closed_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'claim_no']);
        });

        Schema::create('ins_claim_shares', function (Blueprint $table) {
            $this->owner($table);
            $table->foreignId('claim_id')->constrained('ins_claims')->cascadeOnDelete();
            $table->foreignId('treaty_id')->nullable()->constrained('ins_treaties')->restrictOnDelete();
            $table->foreignId('reinsurer_id')->constrained('ins_reinsurers')->restrictOnDelete();
            $table->string('kind', 20);
            $table->decimal('share', 12, 8);
            $table->decimal('retention', 18, 2)->nullable();
            $table->decimal('capacity', 18, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('ins_claim_movements', function (Blueprint $table) {
            $this->owner($table, branch: true);
            $table->foreignId('claim_id')->constrained('ins_claims')->restrictOnDelete();
            $table->string('type', 10);
            $table->date('moved_on')->index();
            $table->decimal('amount', 18, 2);
            $table->string('method', 20)->nullable();
            $table->string('payee')->nullable();
            $table->string('reference', 120)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // How each movement of a claim changed what a reinsurer owes: on everything expected, and on what is already paid.
        Schema::create('ins_claim_cessions', function (Blueprint $table) {
            $this->owner($table);
            $table->foreignId('movement_id')->constrained('ins_claim_movements')->cascadeOnDelete();
            $table->foreignId('claim_id')->constrained('ins_claims')->restrictOnDelete();
            $table->foreignId('claim_share_id')->constrained('ins_claim_shares')->restrictOnDelete();
            $table->foreignId('reinsurer_id')->constrained('ins_reinsurers')->restrictOnDelete();
            $table->decimal('incurred', 18, 2);
            $table->decimal('paid', 18, 2);
            $table->timestamps();
        });

        Schema::create('ins_cessions', function (Blueprint $table) {
            $this->owner($table);
            $table->foreignId('transaction_id')->nullable()->constrained('ins_transactions')->restrictOnDelete();
            $table->foreignId('treaty_id')->nullable()->constrained('ins_treaties')->restrictOnDelete();
            $table->foreignId('reinsurer_id')->constrained('ins_reinsurers')->restrictOnDelete();
            $table->string('kind', 20);
            $table->decimal('share', 12, 8)->default(0);
            $table->date('booked_on')->index();
            $table->date('effective_from');
            $table->date('effective_to');
            $table->decimal('premium', 18, 2);
            $table->decimal('commission', 18, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('ins_settlements', function (Blueprint $table) {
            $this->owner($table);
            $table->string('settlement_no', 30);
            $table->string('type', 30);
            $table->foreignId('intermediary_id')->nullable()->constrained('ins_intermediaries')->restrictOnDelete();
            $table->foreignId('reinsurer_id')->nullable()->constrained('ins_reinsurers')->restrictOnDelete();
            $table->date('settled_on')->index();
            $table->decimal('amount', 18, 2);
            $table->decimal('withholding', 18, 2)->default(0);
            $table->string('method', 20)->nullable();
            $table->string('reference', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'settlement_no']);
        });

        Schema::create('ins_closings', function (Blueprint $table) {
            $this->owner($table);
            $table->date('closed_to');
            foreach (['unearned', 'ceded_unearned', 'deferred_commission', 'deferred_ceded_commission', 'ibnr'] as $column) {
                $table->decimal($column, 18, 2);
            }
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'closed_to']);
        });

        foreach (['underwriter' => 'Underwriter', 'claims_officer' => 'Claims Officer'] as $code => $name) {
            DB::table('roles')->insertOrIgnore([
                'code' => $code, 'name' => $name, 'is_system' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        foreach (DB::table('institutions')->where('mfi_tier', 'BIMA')->pluck('id') as $institutionId) {
            ChartOfAccounts::ensureFor($institutionId);
        }
    }

    /** The roles and accounts stay: users and journals may already use them. */
    public function down(): void
    {
        foreach ([
            'closings', 'settlements', 'cessions', 'claim_cessions', 'claim_movements', 'claim_shares', 'claims', 'receipts', 'instalments',
            'transactions', 'beneficiaries', 'policy_items', 'policies', 'treaty_shares', 'treaties', 'reinsurers', 'intermediaries', 'customers', 'products',
        ] as $table) {
            Schema::dropIfExists('ins_'.$table);
        }
    }

    private function owner(Blueprint $table, bool $branch = false): void
    {
        $table->id();
        $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
        if ($branch) {
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
        }
    }
};
