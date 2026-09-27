<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provisioning_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('min_par_days');
            $table->integer('max_par_days')->nullable();
            $table->decimal('provision_percentage', 8, 2);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('loan_provisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained('loans')->cascadeOnDelete();
            $table->foreignId('provisioning_rule_id')->constrained('provisioning_rules')->cascadeOnDelete();
            $table->decimal('outstanding_principal', 18, 2)->default(0);
            $table->decimal('provision_amount', 18, 2)->default(0);
            $table->date('provision_date');
            $table->unsignedBigInteger('journal_id')->nullable();
            $table->string('status')->default('Active');
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('loan_restructures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained('loans')->cascadeOnDelete();
            $table->string('type')->comment('reschedule,restructure,write_off,reage');
            $table->text('reason');
            $table->integer('old_tenor')->nullable();
            $table->integer('new_tenor')->nullable();
            $table->decimal('old_interest_rate', 8, 4)->nullable();
            $table->decimal('new_interest_rate', 8, 4)->nullable();
            $table->decimal('old_outstanding', 18, 2)->default(0);
            $table->decimal('new_principal', 18, 2)->default(0);
            $table->decimal('arrears_forgiven', 18, 2)->default(0);
            $table->string('status')->default('Draft');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained('loans')->cascadeOnDelete();
            $table->unsignedBigInteger('client_id');
            $table->integer('days_overdue')->default(0);
            $table->string('aging_bucket')->nullable();
            $table->decimal('total_overdue', 18, 2)->default(0);
            $table->foreignId('collection_officer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('strategy')->nullable();
            $table->timestamp('last_action_date')->nullable();
            $table->text('last_action_note')->nullable();
            $table->date('promise_date')->nullable();
            $table->decimal('promise_amount', 18, 2)->nullable();
            $table->boolean('promise_kept')->nullable();
            $table->string('status')->default('Open')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collections');
        Schema::dropIfExists('loan_restructures');
        Schema::dropIfExists('loan_provisions');
        Schema::dropIfExists('provisioning_rules');
    }
};