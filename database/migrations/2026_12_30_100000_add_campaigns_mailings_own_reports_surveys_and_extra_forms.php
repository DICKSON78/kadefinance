<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Messages to many clients: now, on a day, again and again, or when something happens.
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('channel', 10)->default('sms');
            $table->string('subject')->nullable();
            $table->string('message', 1000);
            $table->string('audience', 20);
            $table->json('filters')->nullable();
            $table->string('event', 40)->nullable();
            $table->string('repeats', 12)->default('once');
            $table->dateTime('next_at')->nullable();
            $table->string('status', 12)->default('Draft');
            $table->dateTime('last_ran_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'next_at']);
        });
        // Written with the work it tells of, and sent a moment later.
        Schema::create('outgoing_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 10);
            $table->string('subject')->nullable();
            $table->string('text', 1500);
            $table->string('status', 10)->default('Waiting');
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });
        Schema::table('clients', fn (Blueprint $table) => $table->boolean('no_campaigns')->default(false));

        Schema::create('saved_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('source', 30);
            $table->json('columns');
            $table->json('filters')->nullable();
            $table->json('group_by')->nullable();
            $table->string('sort_by', 60)->nullable();
            $table->boolean('sort_down')->default(false);
            $table->boolean('for_all')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        // A report to the staff, or statements to the clients, that go out by email on fixed days.
        Schema::create('mailings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('kind', 12);
            $table->foreignId('saved_report_id')->nullable()->constrained()->cascadeOnDelete();
            $table->json('emails')->nullable();
            $table->foreignId('loan_product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject');
            $table->string('message', 1000);
            $table->string('repeats', 12);
            $table->date('next_on');
            $table->boolean('is_active')->default(true);
            $table->dateTime('last_sent_at')->nullable();
            $table->unsignedInteger('last_count')->nullable();
            $table->string('last_problem')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('surveys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('description', 500)->nullable();
            // Everything asked, with the points of each answer. A survey that was used is copied, never changed.
            $table->json('questions');
            $table->json('bands')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('survey_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('survey_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('taken_on');
            $table->json('answers');
            $table->integer('score')->default(0);
            $table->string('band')->nullable();
            $table->decimal('likelihood', 5, 2)->nullable();
            $table->timestamps();
        });

        // Forms that an institution adds to its own records.
        Schema::create('extra_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('kind', 20);
            $table->boolean('many')->default(false);
            $table->string('needed_at', 20)->nullable();
            $table->foreignId('loan_product_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('extra_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('extra_form_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('type', 12);
            $table->json('choices')->nullable();
            $table->boolean('is_required')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
        Schema::create('extra_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('extra_form_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('record_id');
            $table->json('data');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['extra_form_id', 'record_id']);
        });
    }

    public function down(): void
    {
        foreach (['extra_rows', 'extra_fields', 'extra_forms', 'survey_replies', 'surveys', 'mailings', 'saved_reports', 'outgoing_messages', 'campaigns'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('no_campaigns'));
    }
};
