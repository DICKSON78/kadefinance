<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The places themselves are loaded afterwards with `php artisan locations:import`. */
    public function up(): void
    {
        Schema::table('districts', function (Blueprint $table) {
            // Off for names that are not a district of that region but are still on old records.
            $table->boolean('is_listed')->default(true);
        });

        Schema::create('wards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('district_id')->constrained('districts')->cascadeOnDelete();
            $table->string('name');
            $table->string('postcode', 5)->nullable();
            $table->unique(['district_id', 'name']);
        });

        Schema::create('streets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ward_id')->constrained('wards')->cascadeOnDelete();
            $table->string('name');
            $table->unique(['ward_id', 'name']);
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->foreignId('district_id')->nullable()->constrained('districts')->nullOnDelete();
        });

        foreach (['institutions', 'branches', 'clients'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('ward_id')->nullable()->constrained('wards')->nullOnDelete();
                $table->foreignId('street_id')->nullable()->constrained('streets')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['institutions', 'branches', 'clients'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('street_id');
                $table->dropConstrainedForeignId('ward_id');
            });
        }

        Schema::table('branches', fn (Blueprint $table) => $table->dropConstrainedForeignId('district_id'));
        Schema::dropIfExists('streets');
        Schema::dropIfExists('wards');
        Schema::table('districts', fn (Blueprint $table) => $table->dropColumn('is_listed'));
    }
};
