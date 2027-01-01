<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Operating, Investing, Financing or Tax (IFRS 18). Empty: the system decides by the code.
        Schema::table('coas', fn (Blueprint $table) => $table->string('section', 20)->nullable()->after('type'));
    }

    public function down(): void
    {
        Schema::table('coas', fn (Blueprint $table) => $table->dropColumn('section'));
    }
};
