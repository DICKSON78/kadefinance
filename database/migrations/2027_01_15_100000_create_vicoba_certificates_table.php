<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Certificates given to groups and to members for their shares, so that a printed one can be checked by its QR code. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vicoba_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('group_id')->constrained('groups')->cascadeOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('group_members')->cascadeOnDelete();
            $table->string('number', 80);
            $table->string('code', 32)->unique();
            $table->json('details');
            $table->date('issued_on');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('replaced_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'member_id', 'replaced_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vicoba_certificates');
    }
};
