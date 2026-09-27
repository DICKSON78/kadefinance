<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('bank_reconciliations');

        Schema::create('bank_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('coa_id')->constrained('coas')->cascadeOnDelete();
            $table->date('started_at');
            $table->date('ended_at');
            $table->decimal('opening_balance', 18, 2)->default(0);
            $table->decimal('cleared_amount', 18, 2)->default(0);
            $table->decimal('closing_balance', 18, 2)->default(0);
            $table->decimal('difference', 18, 2)->default(0);
            $table->json('transactions')->nullable();
            $table->boolean('reconciled')->default(false);
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'coa_id', 'started_at', 'ended_at'], 'br_coa_period_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_reconciliations');

        Schema::create('bank_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('coa_id')->constrained('coas')->cascadeOnDelete();
            $table->date('as_of_date');
            $table->decimal('statement_balance', 18, 2)->default(0);
            $table->decimal('book_balance', 18, 2)->default(0);
            $table->decimal('cleared_amount', 18, 2)->default(0);
            $table->decimal('uncleared_amount', 18, 2)->default(0);
            $table->decimal('difference', 18, 2)->default(0);
            $table->json('cleared_line_ids')->nullable();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'coa_id', 'as_of_date']);
        });
    }
};