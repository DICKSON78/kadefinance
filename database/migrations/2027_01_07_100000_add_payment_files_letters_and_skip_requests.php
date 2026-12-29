<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('payments');
            $table->decimal('total', 18, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('loan_repayments', function (Blueprint $table): void {
            $table->foreignId('payment_file_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 100)->nullable()->comment('Number the bank or phone company gave');
            $table->index(['institution_id', 'reference']);
        });
        Schema::create('letter_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('about', 10)->comment('client or loan');
            $table->string('subject');
            $table->text('body');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['institution_id', 'name']);
        });
        // A letter keeps its own words: a later change of the template leaves it as it was sent.
        Schema::create('letters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('letter_no')->unique();
            $table->foreignId('letter_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('subject');
            $table->text('body');
            $table->date('written_on');
            $table->timestamp('emailed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('skip_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->date('due_on')->comment('The installment the borrower cannot pay');
            $table->string('reason');
            $table->string('status', 10)->default('Waiting');
            $table->boolean('by_client')->default(false);
            $table->foreignId('loan_pause_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('answer')->nullable();
            $table->timestamps();
        });
        Schema::table('loans', fn (Blueprint $table) => $table->string('refusal_reason', 30)->nullable());
        Schema::table('loan_restructures', fn (Blueprint $table) => $table->decimal('fee', 18, 2)->default(0));
    }

    public function down(): void
    {
        Schema::table('loan_restructures', fn (Blueprint $table) => $table->dropColumn('fee'));
        Schema::table('loans', fn (Blueprint $table) => $table->dropColumn('refusal_reason'));
        Schema::dropIfExists('skip_requests');
        Schema::dropIfExists('letters');
        Schema::dropIfExists('letter_templates');
        Schema::table('loan_repayments', function (Blueprint $table): void {
            $table->dropIndex(['institution_id', 'reference']);
            $table->dropConstrainedForeignId('payment_file_id');
            $table->dropColumn('reference');
        });
        Schema::dropIfExists('payment_files');
    }
};
