<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vicoba_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('group_id')->constrained('groups')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('group_members')->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('loan_no');
            $table->decimal('principal', 18, 2);
            $table->decimal('interest_rate', 5, 2)->default(0);
            $table->decimal('interest_amount', 18, 2)->default(0);
            $table->decimal('total_payable', 18, 2)->default(0);
            $table->decimal('balance', 18, 2)->default(0);
            $table->unsignedInteger('term_weeks')->default(0);
            $table->decimal('weekly_installment', 18, 2)->default(0);
            $table->string('status')->default('Open')->comment('Open, Closed');
            $table->date('disbursed_at');
            $table->date('due_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['group_id', 'status']);
        });

        Schema::create('vicoba_loan_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('group_id')->constrained('groups')->cascadeOnDelete();
            $table->foreignId('meeting_id')->nullable()->constrained('vicoba_meetings')->nullOnDelete();
            $table->foreignId('loan_id')->constrained('vicoba_loans')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('group_members')->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->decimal('amount', 18, 2);
            $table->date('paid_at');
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['loan_id']);
        });

        Schema::table('group_members', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('role');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vicoba_loan_repayments');
        Schema::dropIfExists('vicoba_loans');
        if (Schema::hasColumn('group_members', 'is_active')) {
            Schema::table('group_members', function (Blueprint $table) {
                $table->dropColumn('is_active');
            });
        }
    }
};