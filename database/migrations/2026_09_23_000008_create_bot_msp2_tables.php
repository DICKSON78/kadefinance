<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // BOT-licensed banks & financial institutions used by MSP2_07 / MSP2_08.
        Schema::create('bot_banks', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // One supervisory return per institution per calendar quarter.
        Schema::create('bot_msp2_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->smallInteger('year');
            $table->tinyInteger('quarter')->comment('1 = Jan-Mar, 2 = Apr-Jun, 3 = Jul-Sep, 4 = Oct-Dec');
            $table->string('status')->default('draft')->comment('draft, submitted');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'year', 'quarter']);
        });

        // Figure entries for each MSP2_01..MSP2_10 report in a return. Single-row
        // reports store one entry; reference-based reports store one entry per
        // sector / loan product / bank / complaint particular / district.
        Schema::create('bot_msp2_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_id')->constrained('bot_msp2_returns')->cascadeOnDelete();
            $table->string('report', 16)->comment('msp2_01 .. msp2_10');
            $table->string('reference_type', 32)->nullable()->comment('sector, loan_product, bank, complaint_particular, district');
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_label', 190)->nullable();
            $table->json('data');
            $table->timestamps();
            $table->index(['return_id', 'report'], 'msp2_entry_return_report_idx');
            $table->index(['return_id', 'report', 'reference_type', 'reference_id'], 'msp2_entry_ref_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_msp2_entries');
        Schema::dropIfExists('bot_msp2_returns');
        Schema::dropIfExists('bot_banks');
    }
};