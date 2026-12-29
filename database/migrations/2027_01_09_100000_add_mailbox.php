<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_logs', function (Blueprint $table): void {
            $table->json('files')->nullable()->comment('Names of what went along');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['institution_id', 'channel', 'sent_at']);
        });
        Schema::create('mail_stars', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('notification_log_id')->constrained()->cascadeOnDelete();
            $table->unique(['user_id', 'notification_log_id']);
        });
        Schema::create('mail_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 10)->default('email');
            $table->json('recipients')->nullable();
            $table->string('subject')->nullable();
            $table->text('body')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_drafts');
        Schema::dropIfExists('mail_stars');
        Schema::table('notification_logs', function (Blueprint $table): void {
            $table->dropIndex(['institution_id', 'channel', 'sent_at']);
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('files');
        });
    }
};
