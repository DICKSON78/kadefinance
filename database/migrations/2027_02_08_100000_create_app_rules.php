<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who sees which app, and who installs them, where an institution wants it other than usual. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('app_key', 40);
            // One of the two: a rule is for a role, or for one person.
            $table->foreignId('role_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->boolean('allowed');
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'app_key', 'role_id']);
            $table->unique(['institution_id', 'app_key', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_rules');
    }
};
