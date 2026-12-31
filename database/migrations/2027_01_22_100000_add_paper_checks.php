<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->string('verdict', 10)->default('Waiting')->comment('Waiting, Accepted or Refused')->after('size');
            $table->string('refusal_reason')->nullable()->after('verdict');
            $table->date('expires_on')->nullable()->after('refusal_reason');
            $table->foreignId('checked_by')->nullable()->after('expires_on')->constrained('users')->nullOnDelete();
            $table->dateTime('checked_at')->nullable()->after('checked_by');
        });

        Schema::table('loan_products', function (Blueprint $table): void {
            $table->json('papers')->nullable()->comment('Paper => approve or pay; empty means as the institution asks');
        });

        Schema::table('loans', function (Blueprint $table): void {
            $table->string('papers_note')->nullable()->comment('Why it was paid out although papers were missing');
        });
    }

    public function down(): void
    {
        Schema::table('loans', fn (Blueprint $table) => $table->dropColumn('papers_note'));
        Schema::table('loan_products', fn (Blueprint $table) => $table->dropColumn('papers'));
        Schema::table('documents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('checked_by');
            $table->dropColumn(['verdict', 'refusal_reason', 'expires_on', 'checked_at']);
        });
    }
};
