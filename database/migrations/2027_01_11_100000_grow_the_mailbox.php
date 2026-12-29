<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_labels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('colour', 7);
            $table->timestamps();
            $table->unique(['institution_id', 'name']);
        });
        Schema::table('notification_logs', function (Blueprint $table): void {
            $table->string('direction', 3)->default('out')->comment('out or in');
            $table->longText('html')->nullable();
            $table->json('people')->nullable()->comment('to, cc and bcc, when one message went to several');
            $table->string('from_name', 191)->nullable();
            $table->string('from_email', 191)->nullable();
            $table->string('message_id', 191)->nullable()->index();
            $table->unsignedBigInteger('thread_id')->nullable()->index();
            $table->unsignedBigInteger('imap_uid')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('mail_label_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['institution_id', 'direction', 'archived_at', 'sent_at'], 'notification_logs_inbox_index');
        });
        Schema::table('mail_drafts', function (Blueprint $table): void {
            $table->json('cc')->nullable();
            $table->json('bcc')->nullable();
            $table->longText('html')->nullable();
            $table->boolean('is_together')->default(false)->comment('One message to all of them, who see each other');
            $table->foreignId('answer_to')->nullable()->constrained('notification_logs')->nullOnDelete();
            $table->foreignId('mail_label_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('send_at')->nullable()->index();
            $table->timestamp('sending_at')->nullable();
        });
        Schema::create('mail_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('mail_draft_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('notification_log_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('mime', 127);
            $table->unsignedInteger('size');
            $table->string('path')->index();
            $table->boolean('is_inline')->default(false);
            $table->timestamps();
        });
        Schema::create('mail_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('uid_validity')->nullable();
            $table->unsignedBigInteger('last_uid')->default(0);
            $table->timestamp('checked_at')->nullable();
            $table->string('problem')->nullable();
            $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->text('mail_signature')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('mail_signature'));
        Schema::dropIfExists('mail_accounts');
        Schema::dropIfExists('mail_files');
        Schema::table('mail_drafts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('answer_to');
            $table->dropConstrainedForeignId('mail_label_id');
            $table->dropIndex(['send_at']);
            $table->dropColumn(['cc', 'bcc', 'html', 'is_together', 'send_at', 'sending_at']);
        });
        Schema::table('notification_logs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('mail_label_id');
            $table->dropIndex('notification_logs_inbox_index');
            $table->dropIndex(['message_id']);
            $table->dropIndex(['thread_id']);
            $table->dropColumn(['direction', 'html', 'people', 'from_name', 'from_email', 'message_id', 'thread_id', 'imap_uid', 'read_at', 'archived_at']);
        });
        Schema::dropIfExists('mail_labels');
    }
};
