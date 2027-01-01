<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Empty: the system decides by what the account is for.
        Schema::table('coas', fn (Blueprint $table) => $table->boolean('by_hand')->nullable()->after('is_active'));

        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->foreignId('voided_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable()->after('voided_by');
            $table->string('void_reason')->nullable()->after('voided_at');
            $table->index(['reference_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropIndex(['reference_type', 'reference_id']);
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['voided_at', 'void_reason']);
        });
        Schema::table('coas', fn (Blueprint $table) => $table->dropColumn('by_hand'));
    }
};
