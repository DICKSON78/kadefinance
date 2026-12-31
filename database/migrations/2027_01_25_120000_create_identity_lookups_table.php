<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the register of identities said about a client.
        Schema::create('identity_lookups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('source', 60);
            $table->string('id_type', 60)->nullable();
            // Only recognises the number that was asked about; the number itself is on the client.
            $table->char('number_seal', 64);
            $table->string('outcome', 20);
            // The name and birth date the register gave, readable only by this application.
            $table->text('found')->nullable();
            $table->json('compared')->nullable();
            $table->string('reference', 100)->nullable();
            $table->timestamp('agreed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['client_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_lookups');
    }
};
