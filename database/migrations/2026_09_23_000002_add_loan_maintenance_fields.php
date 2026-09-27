<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->unsignedInteger('days_overdue')->default(0)->after('maturity_date');
            $table->string('classification')->nullable()->after('days_overdue');
            $table->boolean('is_non_accrual')->default(false)->after('classification');
            $table->date('non_accrual_date')->nullable()->after('is_non_accrual');
            $table->unsignedSmallInteger('suspense_months')->default(0)->after('non_accrual_date');
            $table->boolean('is_dormant')->default(false)->after('suspense_months');
            $table->date('dormant_date')->nullable()->after('is_dormant');
        });

        Schema::table('savings_accounts', function (Blueprint $table) {
            $table->boolean('is_dormant')->default(false)->after('status');
            $table->date('dormant_date')->nullable()->after('is_dormant');
        });
    }

    public function down(): void
    {
        Schema::table('savings_accounts', function (Blueprint $table) {
            $table->dropColumn(['is_dormant', 'dormant_date']);
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->dropColumn(['days_overdue', 'classification', 'is_non_accrual', 'non_accrual_date', 'is_dormant', 'dormant_date']);
        });
    }
};