<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('savings_accounts', function (Blueprint $table) {
            // out: nothing leaves; in: nothing comes; all: neither.
            $table->string('blocked', 5)->nullable();
            $table->string('block_reason')->nullable();
            $table->date('blocked_on')->nullable();
        });
        Schema::table('charges', function (Blueprint $table) {
            // Savers hear of a new or higher fee before it begins.
            $table->date('starts_on')->nullable();
            $table->decimal('next_amount', 15, 2)->nullable();
            $table->decimal('next_percentage', 8, 4)->nullable();
            $table->date('next_from')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('charges', fn (Blueprint $table) => $table->dropColumn(['starts_on', 'next_amount', 'next_percentage', 'next_from']));
        Schema::table('savings_accounts', fn (Blueprint $table) => $table->dropColumn(['blocked', 'block_reason', 'blocked_on']));
    }
};
