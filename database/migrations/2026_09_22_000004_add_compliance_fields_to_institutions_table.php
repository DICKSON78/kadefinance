<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->string('mfi_tier')->nullable()->comment('Tier2, Tier3, Tier4, VICOBA');
            $table->string('bot_license_no')->nullable();
            $table->date('bot_registration_date')->nullable();
            $table->string('tin_no')->nullable();
            $table->string('bot_supervision')->nullable()->comment('Deposit-taking, Non-deposit-taking');
        });
    }

    public function down(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->dropColumn(['mfi_tier', 'bot_license_no', 'bot_registration_date', 'tin_no', 'bot_supervision']);
        });
    }
};