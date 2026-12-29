<?php

use App\Models\Institution;
use App\Support\ChartOfAccounts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A client who goes to another branch with everything they have there.
        Schema::create('client_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('to_branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('to_officer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->string('status', 20)->default('Waiting');
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'status']);
        });

        Schema::create('loan_officer_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('changed_on');
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // One open case for each late loan, and the reminders that go out while it stays open.
        Schema::create('collection_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('Open');
            $table->string('class', 40);
            $table->unsignedInteger('days_late')->default(0);
            $table->decimal('amount_late', 18, 2)->default(0);
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('next_action_on')->nullable();
            $table->date('opened_on');
            $table->date('closed_on')->nullable();
            $table->string('close_reason')->nullable();
            $table->timestamps();
            $table->index(['loan_id', 'closed_on']);
        });
        Schema::create('collection_case_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_case_id')->constrained()->cascadeOnDelete();
            $table->string('event', 30);
            $table->string('note')->nullable();
            $table->unsignedInteger('days_late')->default(0);
            $table->unsignedBigInteger('dunning_rule_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('dunning_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('loan_product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('from_days');
            $table->unsignedInteger('to_days');
            $table->unsignedInteger('every_days');
            $table->string('channel', 10)->default('sms');
            $table->string('message', 600);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::table('collections', function (Blueprint $table) {
            $table->foreignId('collection_case_id')->nullable()->constrained()->nullOnDelete();
            $table->string('outcome', 30)->nullable();
        });

        // Cash that leaves one branch and is counted at another.
        Schema::create('branch_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('transfer_no', 30);
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_branch_id')->constrained('branches');
            $table->foreignId('to_branch_id')->constrained('branches');
            $table->decimal('amount', 18, 2);
            $table->string('sent_from', 20)->default('Cash');
            $table->string('received_into', 20)->nullable();
            $table->date('sent_on');
            $table->date('received_on')->nullable();
            $table->string('status', 20)->default('On_The_Way');
            $table->string('note')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        // Cash that goes between the safe of a branch and a drawer that is already open.
        Schema::create('till_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('till_session_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 18, 2)->comment('Above zero into the drawer, below zero out of it');
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // A journal that is written often: the accounts are chosen once.
        Schema::create('journal_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('description')->nullable();
            $table->json('debit_accounts');
            $table->json('credit_accounts');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Institution::withoutGlobalScopes()->pluck('id')->each(fn (int $id) => ChartOfAccounts::ensureFor($id));
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_rules');
        Schema::dropIfExists('till_movements');
        Schema::dropIfExists('branch_transfers');
        Schema::table('collections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('collection_case_id');
            $table->dropColumn('outcome');
        });
        Schema::dropIfExists('dunning_rules');
        Schema::dropIfExists('collection_case_events');
        Schema::dropIfExists('collection_cases');
        Schema::dropIfExists('loan_officer_changes');
        Schema::dropIfExists('client_moves');
    }
};
