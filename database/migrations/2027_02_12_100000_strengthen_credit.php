<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When an applicant was refused, and when and how they were told why. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table): void {
            $table->date('refused_on')->nullable();
            $table->date('refusal_told_on')->nullable();
            $table->string('refusal_told_how', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('loans', fn (Blueprint $table) => $table->dropColumn(['refused_on', 'refusal_told_on', 'refusal_told_how']));
    }
};
