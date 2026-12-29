<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_co_borrowers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('relationship')->nullable();
            $table->timestamps();
            $table->unique(['loan_id', 'client_id']);
        });
        Schema::create('originators', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('kind', 20);
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->decimal('commission_pct', 5, 2)->default(0)->comment('Of each loan paid out');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['institution_id', 'name']);
        });
        Schema::create('originator_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('originator_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->date('paid_on');
            $table->string('payment_method', 20);
            $table->string('reference', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason')->nullable();
            $table->timestamps();
        });
        Schema::table('loans', function (Blueprint $table): void {
            $table->foreignId('originator_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('originator_commission', 18, 2)->default(0)->comment('Fixed on the day of the payout');
        });
        Schema::create('leads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('phone', 20);
            $table->string('email')->nullable();
            $table->foreignId('product_id')->nullable()->constrained('loan_products')->nullOnDelete();
            $table->decimal('amount', 18, 2)->nullable();
            $table->unsignedInteger('tenor')->nullable();
            $table->string('purpose')->nullable();
            $table->string('source', 20);
            $table->foreignId('originator_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10)->default('New');
            $table->date('follow_up_on')->nullable();
            $table->string('lost_reason')->nullable();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('loan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'status']);
        });
        Schema::create('lead_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->text('note');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_notes');
        Schema::dropIfExists('leads');
        Schema::table('loans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('originator_id');
            $table->dropColumn('originator_commission');
        });
        Schema::dropIfExists('originator_payments');
        Schema::dropIfExists('originators');
        Schema::dropIfExists('loan_co_borrowers');
    }
};
