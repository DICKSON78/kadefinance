<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An institution asks the platform for help or for more branches, and both sides write until it is settled. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20)->unique();
            $table->string('kind', 20)->default('help');
            $table->string('subject', 160);
            $table->string('page')->nullable();
            $table->string('status', 20)->default('Waiting')->index();
            // Only for a request for branches.
            $table->unsignedSmallInteger('branches_asked')->nullable();
            $table->unsignedSmallInteger('branches_given')->nullable();
            $table->foreignId('billing_invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('support_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('from_platform')->default(false);
            $table->text('body');
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->timestamps();
        });
        Schema::table('institutions', fn (Blueprint $table) => $table->unsignedSmallInteger('extra_branches')->default(0));
    }

    public function down(): void
    {
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn('extra_branches'));
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_requests');
    }
};
