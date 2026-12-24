<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->json('council_profile')->nullable();
        });

        // Null means nobody has asked the member yet, which is not the same as "no".
        Schema::table('clients', function (Blueprint $table) {
            $table->boolean('has_disability')->nullable();
            $table->boolean('is_formally_employed')->nullable();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn(['has_disability', 'is_formally_employed']));
        Schema::table('groups', fn (Blueprint $table) => $table->dropColumn('council_profile'));
    }
};
