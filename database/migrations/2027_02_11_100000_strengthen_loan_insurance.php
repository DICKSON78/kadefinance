<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The borrower chooses their own cover, a claim is followed from its papers to its answer, and unused insurance can go back. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table): void {
            $table->string('insurance_choice', 10)->nullable();
            $table->dateTime('insurance_chosen_at')->nullable();
            $table->foreignId('insurance_chosen_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('own_insurer', 120)->nullable();
            $table->string('own_policy_no', 80)->nullable();
            $table->date('own_policy_until')->nullable();
        });
        Schema::table('insurance_claims', function (Blueprint $table): void {
            $table->date('sent_on')->nullable();
            $table->string('insurer_reference', 80)->nullable();
            $table->json('follow_ups')->nullable();
        });
        Schema::table('client_refunds', function (Blueprint $table): void {
            $table->boolean('from_insurance')->default(false);
            $table->decimal('premium_part', 18, 2)->default(0);
        });

        // Loans written before this rule finish as they started.
        DB::table('loans')->where('insurance_fee', '>', 0)->update(['insurance_choice' => 'Before']);
        DB::table('insurance_claims')->whereNotNull('insurer_id')->update(['sent_on' => DB::raw('DATE(created_at)')]);
    }

    public function down(): void
    {
        Schema::table('client_refunds', fn (Blueprint $table) => $table->dropColumn(['from_insurance', 'premium_part']));
        Schema::table('insurance_claims', fn (Blueprint $table) => $table->dropColumn(['sent_on', 'insurer_reference', 'follow_ups']));
        Schema::table('loans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('insurance_chosen_by');
            $table->dropColumn(['insurance_choice', 'insurance_chosen_at', 'own_insurer', 'own_policy_no', 'own_policy_until']);
        });
    }
};
