<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The fixed and recurring deposit forms set their own rate and term and have no
 * product field, so the required product made every new deposit fail to save.
 */
return new class extends Migration
{
    private const TABLES = ['fixed_deposits', 'recurring_deposits'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('product_id')->nullable()->change());
        }
    }

    /** Fails while deposits without a product exist, rather than losing them. */
    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('product_id')->nullable(false)->change());
        }
    }
};
