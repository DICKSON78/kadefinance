<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paye_bands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->decimal('band_from', 18, 2);
            $table->decimal('band_to', 18, 2)->nullable();
            $table->decimal('rate_pct', 6, 2);
            $table->string('description')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'band_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paye_bands');
    }
};