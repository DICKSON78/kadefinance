<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each account that holds money has an account of its own in the books.
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->string('kind', 20)->default('Bank')->after('name');
            $table->string('provider', 30)->nullable()->after('bank_name');
            // Cash in a box has no number.
            $table->string('account_number')->nullable()->change();
            $table->foreignId('coa_id')->nullable()->unique()->constrained('coas');
            $table->boolean('is_main')->default(false);
        });

        Schema::create('money_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('move_no', 20);
            $table->string('kind', 10);
            $table->foreignId('from_coa_id')->nullable()->constrained('coas');
            $table->foreignId('to_coa_id')->nullable()->constrained('coas');
            $table->string('source', 30)->nullable();
            $table->decimal('amount', 18, 2);
            $table->decimal('fee', 18, 2)->default(0);
            $table->date('moved_on');
            $table->string('reference', 100)->nullable();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'move_no']);
        });

        Schema::create('bank_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('coa_id')->constrained('coas');
            $table->string('name');
            $table->string('fingerprint', 64);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('closing_balance', 18, 2)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['coa_id', 'fingerprint']);
        });

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bank_statement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('coa_id')->constrained('coas');
            $table->date('happened_on');
            $table->string('description', 500)->nullable();
            $table->string('reference', 100)->nullable();
            // Above zero came in, below zero went out.
            $table->decimal('amount', 18, 2);
            $table->decimal('balance', 18, 2)->nullable();
            $table->timestamps();
            $table->index(['coa_id', 'happened_on']);
        });

        // One deposit at the bank can be many payments in the books.
        Schema::create('bank_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bank_statement_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('journal_entry_line_id')->unique()->constrained('journal_entry_lines')->cascadeOnDelete();
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('bank_reconciliations', function (Blueprint $table) {
            $table->decimal('waiting_amount', 18, 2)->default(0)->after('difference');
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
        });

        // Where the borrower wants the loan, and where each part of it really went.
        Schema::table('loans', function (Blueprint $table) {
            $table->string('payout_provider', 30)->nullable()->after('payout_method');
            $table->string('payout_name', 120)->nullable()->after('payout_account');
        });

        Schema::create('money_sendings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('loan_adjustment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('coa_id')->nullable()->constrained('coas');
            $table->date('sent_on');
            $table->decimal('amount', 18, 2);
            $table->string('method', 20);
            $table->string('provider', 30)->nullable();
            $table->string('account_no', 40)->nullable();
            $table->string('account_name', 120)->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('note')->nullable();
            $table->string('status', 20)->default('Sent');
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('settled_at')->nullable();
            $table->string('settled_note')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'sent_on']);
            $table->index(['institution_id', 'method', 'provider']);
            $table->index(['institution_id', 'account_no']);
            $table->index(['institution_id', 'reference']);
        });

        Schema::create('audit_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('finding_no', 20);
            $table->string('check_key', 40)->nullable();
            $table->string('title');
            $table->text('detail');
            $table->text('advice')->nullable();
            $table->string('risk', 10);
            $table->decimal('amount', 18, 2)->nullable();
            $table->string('status', 10)->default('Open');
            $table->date('answer_by')->nullable();
            $table->text('answer')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->text('closing_note')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'finding_no']);
        });

        // A chain of seals over the journals and the audit trail: a record that is changed or removed breaks it.
        Schema::create('audit_seals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->unsignedBigInteger('from_id');
            $table->unsignedBigInteger('to_id');
            $table->unsignedInteger('records');
            // Journals that were drafts when the seal was made, and drafts of earlier seals that were posted since.
            $table->json('left_out')->nullable();
            $table->json('came_later')->nullable();
            $table->char('seal', 64);
            $table->timestamp('created_at')->nullable();
            $table->unique(['institution_id', 'kind', 'to_id']);
        });

        if (DB::table('roles')->where('code', 'director')->exists() && DB::table('roles')->where('code', 'auditor')->doesntExist()) {
            DB::table('roles')->insert(['code' => 'auditor', 'name' => 'Auditor', 'is_system' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('roles')->where('code', 'auditor')->delete();
        Schema::dropIfExists('audit_seals');
        Schema::dropIfExists('audit_findings');
        Schema::dropIfExists('money_sendings');
        Schema::table('loans', fn (Blueprint $table) => $table->dropColumn(['payout_provider', 'payout_name']));
        Schema::table('bank_reconciliations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('checked_by');
            $table->dropColumn(['waiting_amount', 'checked_at']);
        });
        Schema::dropIfExists('bank_matches');
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_statements');
        Schema::dropIfExists('money_moves');
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coa_id');
            $table->dropColumn(['kind', 'provider', 'is_main']);
        });
    }
};
