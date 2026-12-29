<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('decision_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('loan_products')->cascadeOnDelete();
            $table->string('name');
            $table->string('field', 30);
            $table->string('test', 10);
            $table->decimal('value', 18, 2)->nullable();
            $table->string('outcome', 10);
            $table->smallInteger('points')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::table('loan_products', function (Blueprint $table): void {
            $table->unsignedTinyInteger('min_score')->nullable()->comment('Below it only a director approves');
            $table->unsignedSmallInteger('bureau_days')->nullable()->comment('A credit bureau report no older than this is needed');
        });
        Schema::create('bureau_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('bureau');
            $table->string('reference', 100)->nullable();
            $table->date('reported_on');
            $table->unsignedSmallInteger('score')->nullable();
            $table->unsignedSmallInteger('open_loans')->nullable();
            $table->decimal('total_debt', 18, 2)->nullable();
            $table->decimal('late_amount', 18, 2)->nullable();
            $table->unsignedSmallInteger('worst_days_late')->nullable();
            $table->unsignedSmallInteger('defaults')->nullable();
            $table->string('note')->nullable();
            $table->boolean('is_fetched')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['client_id', 'reported_on']);
        });
        Schema::create('client_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->boolean('id_seen')->default(false);
            $table->boolean('face_matches')->default(false);
            $table->boolean('address_seen')->default(false);
            $table->boolean('lists_checked')->default(false)->comment('Looked up on the lists of people nobody may deal with');
            $table->string('risk', 10);
            $table->boolean('passed');
            $table->string('note')->nullable();
            $table->date('checked_on');
            $table->date('next_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['client_id', 'checked_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_checks');
        Schema::dropIfExists('bureau_reports');
        Schema::table('loan_products', fn (Blueprint $table) => $table->dropColumn(['min_score', 'bureau_days']));
        Schema::dropIfExists('decision_rules');
    }
};
