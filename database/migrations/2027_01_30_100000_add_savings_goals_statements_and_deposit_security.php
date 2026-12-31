<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('savings_accounts', function (Blueprint $table) {
            // What the owner saves for. Locked: nothing leaves before the amount or the day is reached.
            $table->string('goal_name', 120)->nullable();
            $table->decimal('goal_amount', 18, 2)->nullable();
            $table->date('goal_date')->nullable();
            $table->boolean('goal_locked')->default(false);
            $table->date('goal_reached_on')->nullable();
        });
        Schema::table('outgoing_messages', function (Blueprint $table) {
            // An email that carries the statement of an account for one month; made when it leaves.
            $table->foreignId('savings_account_id')->nullable()->constrained()->nullOnDelete();
            $table->date('statement_month')->nullable();
            $table->unique(['savings_account_id', 'statement_month']);
        });
        Schema::table('loan_guarantees', function (Blueprint $table) {
            // A fixed deposit can stand behind a loan too. When it ends, the hold follows the money.
            $table->unsignedBigInteger('savings_account_id')->nullable()->change();
            $table->foreignId('fixed_deposit_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('loan_guarantees')->whereNull('savings_account_id')->delete();
        Schema::table('loan_guarantees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fixed_deposit_id');
            $table->unsignedBigInteger('savings_account_id')->nullable(false)->change();
        });
        Schema::table('outgoing_messages', function (Blueprint $table) {
            $table->dropForeign(['savings_account_id']);
            $table->dropUnique(['savings_account_id', 'statement_month']);
            $table->dropColumn(['savings_account_id', 'statement_month']);
        });
        Schema::table('savings_accounts', fn (Blueprint $table) => $table->dropColumn(['goal_name', 'goal_amount', 'goal_date', 'goal_locked', 'goal_reached_on']));
    }
};
