<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->foreignId('center_meeting_id')->nullable()->constrained('center_meetings')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reversal_reason')->nullable();
        });

        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->foreignId('center_meeting_id')->nullable()->constrained('center_meetings')->nullOnDelete();
            $table->foreignId('savings_transaction_id')->nullable()->constrained('savings_transactions')->nullOnDelete();
        });

        Schema::table('savings_accounts', function (Blueprint $table) {
            $table->decimal('held_amount', 18, 2)->default(0);
            $table->string('held_reason')->nullable();
        });

        Schema::table('vicoba_loans', function (Blueprint $table) {
            $table->foreignId('meeting_id')->nullable()->constrained('vicoba_meetings')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('vicoba_loans', fn (Blueprint $table) => $table->dropConstrainedForeignId('meeting_id'));
        Schema::table('savings_accounts', fn (Blueprint $table) => $table->dropColumn(['held_amount', 'held_reason']));

        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('center_meeting_id');
            $table->dropConstrainedForeignId('savings_transaction_id');
        });

        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('center_meeting_id');
            $table->dropConstrainedForeignId('reversed_by');
            $table->dropColumn(['reversed_at', 'reversal_reason']);
        });
    }
};
