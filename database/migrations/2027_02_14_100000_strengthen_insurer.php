<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Claims settled without an assessor, refusals told in writing, what identifies a vehicle, and losses customers report themselves. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ins_claims', function (Blueprint $table): void {
            $table->boolean('without_assessor')->default(false);
            $table->string('refusal_reason', 30)->nullable();
            $table->date('refused_on')->nullable();
            $table->date('refusal_told_on')->nullable();
            $table->string('refusal_told_how', 30)->nullable();
        });

        Schema::table('ins_policy_items', function (Blueprint $table): void {
            $table->string('chassis', 40)->nullable()->index();
            $table->string('make', 60)->nullable();
            $table->string('model', 60)->nullable();
            $table->unsignedSmallInteger('made_in')->nullable();
            $table->string('sticker_no', 60)->nullable();
            $table->string('cover_note_no', 60)->nullable();
        });

        Schema::create('ins_loss_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('policy_id')->constrained('ins_policies')->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('ins_policy_items')->nullOnDelete();
            $table->foreignId('claim_id')->nullable()->constrained('ins_claims')->nullOnDelete();
            $table->string('status', 20)->default('New')->index();
            $table->date('loss_on');
            $table->string('cause');
            $table->string('place')->nullable();
            $table->text('description');
            $table->decimal('estimate', 18, 2);
            $table->string('answer', 500)->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ins_loss_reports');
        Schema::table('ins_policy_items', function (Blueprint $table): void {
            $table->dropIndex(['chassis']);
            $table->dropColumn(['chassis', 'make', 'model', 'made_in', 'sticker_no', 'cover_note_no']);
        });
        Schema::table('ins_claims', fn (Blueprint $table) => $table->dropColumn(['without_assessor', 'refusal_reason', 'refused_on', 'refusal_told_on', 'refusal_told_how']));
    }
};
