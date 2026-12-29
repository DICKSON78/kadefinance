<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('year_closings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('profit', 18, 2)->comment('Below zero is a loss');
            $table->decimal('to_reserve', 18, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->string('reopen_reason')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'year']);
        });
        // Empty for the roles of the platform; otherwise the role belongs to one institution.
        Schema::table('roles', fn (Blueprint $table) => $table->foreignId('institution_id')->nullable()->constrained()->cascadeOnDelete());
    }

    public function down(): void
    {
        Schema::table('roles', fn (Blueprint $table) => $table->dropConstrainedForeignId('institution_id'));
        Schema::dropIfExists('year_closings');
    }
};
