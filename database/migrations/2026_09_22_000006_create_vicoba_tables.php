<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->boolean('is_vicoba')->default(false);
            $table->decimal('loan_fund', 18, 2)->default(0);
            $table->decimal('social_fund', 18, 2)->default(0);
            $table->json('vicoba_config')->nullable()->comment('share_value, social_fund_amount, fine_amount, max_loan_multiple, interest_rate, cycle_months, meeting_day');
        });

        Schema::table('group_members', function (Blueprint $table) {
            $table->string('member_no')->nullable();
            $table->decimal('share_capital', 18, 2)->default(0);
            $table->decimal('social_fund', 18, 2)->default(0);
            $table->date('joined_at')->nullable();
        });

        Schema::create('vicoba_meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('group_id')->constrained('groups')->cascadeOnDelete();
            $table->string('meeting_no');
            $table->date('meeting_date');
            $table->string('status')->default('Open')->comment('Open, Closed');
            $table->decimal('shares_collected', 18, 2)->default(0);
            $table->decimal('social_fund_collected', 18, 2)->default(0);
            $table->decimal('fines_collected', 18, 2)->default(0);
            $table->decimal('loan_repayments_collected', 18, 2)->default(0);
            $table->decimal('loans_disbursed', 18, 2)->default(0);
            $table->decimal('cash_in', 18, 2)->default(0);
            $table->decimal('cash_out', 18, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'meeting_no']);
        });

        Schema::create('vicoba_meeting_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('meeting_id')->constrained('vicoba_meetings')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('group_members')->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->integer('shares')->default(0);
            $table->decimal('share_amount', 18, 2)->default(0);
            $table->decimal('social_fund', 18, 2)->default(0);
            $table->decimal('fine', 18, 2)->default(0);
            $table->decimal('loan_repayment', 18, 2)->default(0);
            $table->decimal('loan_disbursed', 18, 2)->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('vicoba_fund_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('group_id')->constrained('groups')->cascadeOnDelete();
            $table->foreignId('meeting_id')->nullable()->constrained('vicoba_meetings')->nullOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('group_members')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('type')->comment('Share, Social_Fund, Fine, Loan_Given, Loan_Returned, Disbursement, Adjustment');
            $table->string('direction')->comment('in, out');
            $table->decimal('amount', 18, 2)->default(0);
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vicoba_fund_ledger');
        Schema::dropIfExists('vicoba_meeting_items');
        Schema::dropIfExists('vicoba_meetings');
        Schema::table('group_members', function (Blueprint $table) {
            $table->dropColumn(['member_no', 'share_capital', 'social_fund', 'joined_at']);
        });
        Schema::table('groups', function (Blueprint $table) {
            $table->dropColumn(['is_vicoba', 'loan_fund', 'social_fund', 'vicoba_config']);
        });
    }
};