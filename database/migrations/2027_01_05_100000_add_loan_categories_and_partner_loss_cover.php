<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['institution_id', 'name']);
        });
        Schema::table('loan_products', fn (Blueprint $table) => $table->foreignId('loan_category_id')->nullable()->constrained()->nullOnDelete());
        Schema::table('funding_partners', function (Blueprint $table): void {
            $table->decimal('cover_pct', 5, 2)->default(0)->comment('Losses the partner carries for us, in % of our principal lent with it');
            $table->unsignedSmallInteger('cover_days')->default(90)->comment('Days late before the cover can be claimed');
        });
        Schema::create('partner_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('funding_partner_id')->constrained()->restrictOnDelete();
            $table->foreignId('loan_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->date('claimed_on');
            $table->string('status', 10)->default('Held');
            $table->date('ended_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['funding_partner_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_claims');
        Schema::table('funding_partners', fn (Blueprint $table) => $table->dropColumn(['cover_pct', 'cover_days']));
        Schema::table('loan_products', fn (Blueprint $table) => $table->dropConstrainedForeignId('loan_category_id'));
        Schema::dropIfExists('loan_categories');
    }
};
