<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->date('written_off_at')->nullable()->after('dormant_date');
            $table->decimal('written_off_amount', 15, 2)->default(0)->after('written_off_at');
            $table->string('write_off_reason', 500)->nullable()->after('written_off_amount');
            $table->unsignedBigInteger('written_off_by')->nullable()->after('write_off_reason');
            $table->boolean('is_restructured')->default(false)->after('written_off_by');
            $table->date('restructured_at')->nullable()->after('is_restructured');
            $table->unsignedSmallInteger('restructure_count')->default(0)->after('restructured_at');
        });
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropColumn(['written_off_at', 'written_off_amount', 'write_off_reason', 'written_off_by', 'is_restructured', 'restructured_at', 'restructure_count']);
        });
    }
};