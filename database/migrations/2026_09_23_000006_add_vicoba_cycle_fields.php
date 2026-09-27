<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->unsignedInteger('cycle_number')->default(1)->after('vicoba_config');
            $table->string('cycle_status')->default('Active')->after('cycle_number')->comment('Active, Closed, ShareOut');
            $table->date('cycle_started_at')->nullable()->after('cycle_status');
            $table->date('last_share_out_at')->nullable()->after('cycle_started_at');
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropColumn(['cycle_number', 'cycle_status', 'cycle_started_at', 'last_share_out_at']);
        });
    }
};