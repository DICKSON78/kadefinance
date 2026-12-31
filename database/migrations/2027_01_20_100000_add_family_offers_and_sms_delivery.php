<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('full_name');
            $table->string('relationship', 20);
            $table->string('gender', 10)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('occupation')->nullable();
            $table->boolean('is_dependent')->default(false);
            $table->foreignId('same_client_id')->nullable()->constrained('clients')->nullOnDelete()->comment('When this person is a client too');
            $table->timestamps();
        });

        Schema::create('loan_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->boolean('is_agreed');
            $table->json('terms')->comment('What the borrower had before their eyes');
            $table->string('seal', 64);
            $table->string('code', 12)->unique();
            $table->string('phone', 20)->comment('The phone they signed in with');
            $table->string('ip', 45)->nullable();
            $table->string('device')->nullable();
            $table->string('reason')->nullable();
            $table->dateTime('answered_at');
            $table->timestamps();
        });

        Schema::table('notification_logs', function (Blueprint $table): void {
            $table->string('gateway', 20)->nullable();
            $table->string('gateway_ref', 100)->nullable();
            $table->string('delivery', 12)->nullable()->comment('Waiting, Delivered or Lost');
            $table->string('delivery_note')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->index(['delivery', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::table('notification_logs', function (Blueprint $table): void {
            $table->dropIndex(['delivery', 'sent_at']);
            $table->dropColumn(['gateway', 'gateway_ref', 'delivery', 'delivery_note', 'delivered_at']);
        });
        Schema::dropIfExists('loan_offers');
        Schema::dropIfExists('family_members');
    }
};
