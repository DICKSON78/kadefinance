<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->morphs('signable');
            $table->string('ref', 40)->default('');
            // Text, not JSON: the database may reorder JSON, and the seal is made over the exact words.
            $table->text('steps');
            $table->longText('content');
            $table->string('status', 20)->default('Open');
            $table->string('check_code', 16)->nullable()->unique();
            $table->string('stamp_path')->nullable();
            $table->string('seal', 64)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('void_reason')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'kind', 'status']);
        });

        Schema::create('signatures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('signing_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('step');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('title')->nullable();
            $table->string('signature_path');
            $table->string('note')->nullable();
            $table->timestamp('signed_at');
            $table->string('seal', 64);
            $table->timestamps();
            $table->unique(['signing_id', 'step']);
            $table->unique(['signing_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signatures');
        Schema::dropIfExists('signings');
    }
};
