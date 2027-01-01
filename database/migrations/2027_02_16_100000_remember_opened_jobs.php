<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What waits for somebody and was opened by them stays on the list, but the bell no longer counts it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opened_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('job', 40);
            $table->timestamp('opened_at');
            $table->unique(['user_id', 'job']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opened_jobs');
    }
};
