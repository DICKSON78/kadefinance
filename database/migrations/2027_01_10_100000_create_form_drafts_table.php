<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('page', 191);
            $table->string('query', 500)->nullable();
            $table->longText('data');
            $table->timestamps();
            $table->index(['user_id', 'page']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_drafts');
    }
};
