<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Two institutions may both have a group VG-001 or a product BIZ; inside one institution a code is used once. */
return new class extends Migration
{
    private const TABLES = ['groups', 'loan_products', 'savings_products', 'charges'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->unique(['institution_id', 'code']);
                $table->dropUnique(['code']);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->unique('code');
                // The foreign key keeps an index of its own.
                $table->index('institution_id', $table->getTable().'_institution_id_back');
                $table->dropUnique(['institution_id', 'code']);
            });
        }
    }
};
