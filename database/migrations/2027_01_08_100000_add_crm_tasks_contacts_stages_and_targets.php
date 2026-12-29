<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_stages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->unsignedTinyInteger('chance')->comment('How many of a hundred at this stage become loans');
            $table->unsignedTinyInteger('place');
            $table->timestamps();
        });
        Schema::table('leads', function (Blueprint $table): void {
            $table->foreignId('lead_stage_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('stage_since')->nullable();
        });
        Schema::create('crm_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('title');
            $table->text('note')->nullable();
            $table->date('due_on');
            $table->string('due_at', 5)->nullable();
            $table->foreignId('assigned_to')->constrained('users')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['assigned_to', 'done_at', 'due_on']);
        });
        // Talks with a client that belong to no late loan; those are in `collections`.
        Schema::create('crm_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crm_task_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10);
            $table->text('note');
            $table->timestamp('happened_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['client_id', 'happened_at']);
        });
        Schema::create('officer_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('month')->comment('Its first day');
            $table->unsignedInteger('clients')->default(0);
            $table->unsignedInteger('loans')->default(0);
            $table->decimal('lent', 18, 2)->default(0);
            $table->decimal('collected', 18, 2)->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'month']);
        });
        Schema::table('clients', fn (Blueprint $table) => $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete());
        // The audit trail remembers who registered the clients of before.
        DB::table('audit_logs')->where('action', 'CREATE')->where('entity_type', 'Client')->whereNotNull('user_id')->orderBy('id')->select(['id', 'entity_id', 'user_id'])->lazyById(500)
            ->each(fn (object $row) => DB::table('clients')->where('id', $row->entity_id)->whereNull('registered_by')->whereExists(fn ($user) => $user->from('users')->where('users.id', $row->user_id))->update(['registered_by' => $row->user_id]));
    }

    public function down(): void
    {
        Schema::table('clients', fn (Blueprint $table) => $table->dropConstrainedForeignId('registered_by'));
        Schema::dropIfExists('officer_targets');
        Schema::dropIfExists('crm_contacts');
        Schema::dropIfExists('crm_tasks');
        Schema::table('leads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('lead_stage_id');
            $table->dropColumn('stage_since');
        });
        Schema::dropIfExists('lead_stages');
    }
};
