<?php

use App\Models\Campaign;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Offers only to those who agreed, clients who bring clients, and why clients leave. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            $table->boolean('wants_offers')->default(false);
            $table->dateTime('offers_agreed_at')->nullable();
            $table->string('offers_agreed_how', 30)->nullable();
            $table->foreignId('brought_by')->nullable()->constrained('clients')->nullOnDelete();
            $table->date('left_on')->nullable();
            $table->string('left_reason', 40)->nullable();
            $table->string('left_note')->nullable();
        });
        Schema::table('campaigns', fn (Blueprint $table) => $table->string('kind', 10)->default(Campaign::OFFER));
        // What speaks of a client's own loan or savings needs no new consent.
        DB::table('campaigns')->where(fn ($any) => $any->whereNotNull('event')->orWhereIn('audience', ['late', 'due', 'approved']))->update(['kind' => Campaign::SERVICE]);
        Schema::create('referral_rewards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->comment('Who brought somebody');
            $table->foreignId('brought_id')->constrained('clients')->comment('Who was brought');
            $table->decimal('amount', 18, 2);
            $table->date('paid_on');
            $table->string('payment_method', 30);
            $table->string('reference', 100)->nullable();
            $table->dateTime('reversed_at')->nullable();
            $table->string('reversal_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_rewards');
        Schema::table('campaigns', fn (Blueprint $table) => $table->dropColumn('kind'));
        Schema::table('clients', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('brought_by');
            $table->dropColumn(['wants_offers', 'offers_agreed_at', 'offers_agreed_how', 'left_on', 'left_reason', 'left_note']);
        });
    }
};
