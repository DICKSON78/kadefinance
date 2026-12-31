<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->string('outcome', 10)->comment('Approved or Refused');
            $table->decimal('amount', 18, 2);
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decided_by_name');
            $table->string('decided_as')->nullable()->comment('Roles on that day');
            $table->text('note')->nullable();
            // Text, not JSON: some databases reorder JSON, and the seal is over the exact words.
            $table->longText('facts');
            $table->string('seal', 64);
            $table->dateTime('decided_at');
            $table->timestamps();
        });

        Schema::create('work_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('subject')->comment('How the provider names the person; it never changes, an email may');
            $table->string('email')->nullable()->comment('Only to show which account it is');
            $table->dateTime('last_used_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'subject']);
            $table->unique(['user_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_accounts');
        Schema::dropIfExists('loan_decisions');
    }
};
