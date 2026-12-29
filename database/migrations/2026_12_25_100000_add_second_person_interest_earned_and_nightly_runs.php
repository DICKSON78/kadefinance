<?php

use App\Models\Institution;
use App\Support\ChartOfAccounts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('action', 80);
            $table->string('method', 10);
            $table->string('path');
            $table->string('from_path')->nullable();
            $table->string('subject')->nullable();
            $table->decimal('amount', 18, 2)->nullable();
            $table->json('input');
            $table->string('status', 20)->default('Waiting');
            $table->foreignId('made_by')->constrained('users');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'status']);
        });

        Schema::create('nightly_runs', function (Blueprint $table): void {
            $table->id();
            $table->date('ran_for');
            $table->string('step', 60);
            $table->unsignedInteger('done')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->text('problems')->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        Institution::withoutGlobalScopes()->pluck('id')->each(fn (int $id) => ChartOfAccounts::ensureFor($id));
    }

    public function down(): void
    {
        Schema::dropIfExists('nightly_runs');
        Schema::dropIfExists('approval_requests');
    }
};
