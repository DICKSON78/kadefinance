<?php

use App\Models\Institution;
use App\Support\ChartOfAccounts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lenders who put money into our loans.
        Schema::create('funding_partners', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('contact_person')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->decimal('share_percent', 5, 2);
            $table->decimal('interest_percent', 5, 2)->default(100);
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('partner_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('funding_partner_id')->constrained()->restrictOnDelete();
            $table->string('direction', 3)->comment('in: the partner paid us, out: we paid the partner');
            $table->decimal('amount', 18, 2);
            $table->date('paid_on');
            $table->string('payment_method', 30);
            $table->string('reference')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason')->nullable();
            $table->timestamps();
        });

        Schema::table('loans', function (Blueprint $table): void {
            $table->foreignId('funding_partner_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('partner_share', 5, 2)->default(0);
            $table->decimal('partner_interest_share', 5, 2)->default(0);
        });

        Schema::table('loan_repayments', function (Blueprint $table): void {
            // The order in which payments and pauses were counted on the loan. It differs from the id once an older one is put right.
            $table->unsignedBigInteger('sequence')->default(0);
            $table->string('excess_to', 20)->nullable();
            $table->decimal('partner_principal', 18, 2)->default(0);
            $table->decimal('partner_interest', 18, 2)->default(0);
            $table->index(['loan_id', 'sequence']);
        });
        DB::table('loan_repayments')->update(['sequence' => DB::raw('id')]);

        Schema::create('loan_recoveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->string('receipt_no', 40);
            $table->date('paid_on');
            $table->decimal('amount', 18, 2);
            $table->decimal('partner_amount', 18, 2)->default(0);
            $table->string('payment_method', 30);
            $table->string('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reversal_reason')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'paid_on']);
        });

        Schema::create('loan_pauses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->uuid('batch')->nullable()->index();
            $table->date('starts_on');
            $table->unsignedSmallInteger('length');
            $table->string('unit', 10);
            $table->string('interest', 10)->comment('free or charged');
            $table->decimal('interest_added', 18, 2)->default(0);
            $table->string('reason');
            $table->boolean('distress')->default(false);
            $table->unsignedBigInteger('sequence');
            $table->json('state_before');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('api_tokens', function (Blueprint $table): void {
            $table->foreignId('institution_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('hint', 12)->nullable();
        });

        Schema::create('api_replies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('api_token_id')->constrained()->cascadeOnDelete();
            $table->string('key', 100);
            $table->string('request_hash', 64);
            $table->unsignedSmallInteger('status')->nullable();
            $table->longText('body')->nullable();
            $table->timestamps();
            $table->unique(['api_token_id', 'key']);
            $table->index('created_at');
        });

        Schema::create('webhook_endpoints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('url', 500);
            $table->text('secret');
            $table->json('events');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('webhook_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('webhook_endpoint_id')->constrained()->cascadeOnDelete();
            $table->uuid('event_id');
            $table->string('event', 60);
            $table->json('payload');
            $table->string('status', 10)->default('Waiting')->comment('Waiting, Sent or Failed');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_try_at')->nullable();
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->string('problem')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_try_at']);
        });

        Schema::create('ins_claim_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('ins_products')->cascadeOnDelete();
            $table->string('check', 40);
            $table->decimal('value', 18, 2)->nullable();
            $table->string('action', 10)->comment('flag or stop');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('ins_claims', function (Blueprint $table): void {
            $table->json('screening')->nullable();
            $table->timestamp('screened_at')->nullable();
        });

        Schema::table('loan_provisions', function (Blueprint $table): void {
            $table->foreignId('provisioning_rule_id')->nullable()->change();
            $table->string('method', 10)->default('bands');
            $table->unsignedTinyInteger('stage')->nullable();
            $table->decimal('default_chance', 7, 4)->nullable();
            $table->decimal('loss_share', 7, 4)->nullable();
        });

        Institution::withoutGlobalScopes()->pluck('id')->each(fn (int $id) => ChartOfAccounts::ensureFor($id));
    }

    public function down(): void
    {
        Schema::table('loan_provisions', fn (Blueprint $table) => $table->dropColumn(['method', 'stage', 'default_chance', 'loss_share']));
        Schema::table('ins_claims', fn (Blueprint $table) => $table->dropColumn(['screening', 'screened_at']));
        Schema::dropIfExists('ins_claim_rules');
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_endpoints');
        Schema::dropIfExists('api_replies');
        Schema::table('api_tokens', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('institution_id');
            $table->dropColumn('hint');
        });
        Schema::dropIfExists('loan_pauses');
        Schema::dropIfExists('loan_recoveries');
        Schema::table('loan_repayments', function (Blueprint $table): void {
            $table->dropIndex(['loan_id', 'sequence']);
            $table->dropColumn(['sequence', 'excess_to', 'partner_principal', 'partner_interest']);
        });
        Schema::table('loans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('funding_partner_id');
            $table->dropColumn(['partner_share', 'partner_interest_share']);
        });
        Schema::dropIfExists('partner_payments');
        Schema::dropIfExists('funding_partners');
    }
};
