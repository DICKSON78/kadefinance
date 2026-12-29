<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('securities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name');
            $table->string('kind', 20);
            $table->decimal('lent_share', 5, 2)->default(50)->comment('Part of the market value that may be lent against, in %');
            $table->unsignedSmallInteger('price_days')->default(0)->comment('Days a price stays good; zero is for ever');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['institution_id', 'code']);
        });
        Schema::create('security_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('security_id')->constrained()->cascadeOnDelete();
            $table->date('priced_on');
            $table->decimal('price', 18, 4);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['security_id', 'priced_on']);
        });
        Schema::table('collaterals', function (Blueprint $table): void {
            $table->foreignId('security_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 18, 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('collaterals', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('security_id');
            $table->dropColumn('quantity');
        });
        Schema::dropIfExists('security_prices');
        Schema::dropIfExists('securities');
    }
};
