<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('marital_status', 30)->nullable()->after('occupation');
            $table->unsignedInteger('dependents')->default(0)->after('marital_status');
            $table->decimal('monthly_income', 15, 2)->default(0)->after('dependents');
            $table->decimal('monthly_expenses', 15, 2)->default(0)->after('monthly_income');
            $table->decimal('estimated_assets', 15, 2)->default(0)->after('monthly_expenses');
            $table->string('other_loan_details', 500)->nullable()->after('estimated_assets');
            $table->boolean('is_pep')->default(false)->after('other_loan_details');
            $table->boolean('consent_shared')->default(false)->after('is_pep');
            $table->date('consent_date')->nullable()->after('consent_shared');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['marital_status', 'dependents', 'monthly_income', 'monthly_expenses', 'estimated_assets', 'other_loan_details', 'is_pep', 'consent_shared', 'consent_date']);
        });
    }
};