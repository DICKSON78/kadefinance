<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Video meetings of the staff of an institution: who is asked, who came, what was decided and who does what. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            // A meeting of a savings group: its members are asked too. Without it only staff can be.
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 30);
            $table->string('title', 150);
            $table->text('agenda')->nullable();
            $table->dateTime('starts_at');
            $table->unsignedSmallInteger('minutes_long')->default(60);
            $table->string('repeats', 10)->nullable();
            $table->string('status', 12)->default('Planned');
            $table->foreignId('host_id')->nullable()->constrained('users')->nullOnDelete();
            $table->longText('minutes')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->dateTime('reminded_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->dateTime('told_at')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'number']);
            $table->index(['institution_id', 'status', 'starts_at']);
        });
        Schema::create('online_meeting_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('online_meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('answer', 3)->nullable();
            $table->dateTime('joined_at')->nullable();
            $table->dateTime('seen_at')->nullable();
            $table->string('seat', 20)->nullable();
            $table->boolean('writes')->default(false);
            $table->boolean('by_hand')->default(false);
            $table->timestamps();
            $table->unique(['online_meeting_id', 'user_id']);
            $table->unique(['online_meeting_id', 'client_id']);
        });
        Schema::create('online_meeting_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('online_meeting_id')->constrained()->cascadeOnDelete();
            $table->string('what');
            $table->string('who', 120)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->dateTime('done_at')->nullable();
            $table->timestamps();
        });
        // What two browsers write to each other before they are connected. It is deleted once it is read.
        Schema::create('online_meeting_letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_meeting_id')->constrained()->cascadeOnDelete();
            $table->string('from_seat', 20);
            $table->string('to_seat', 20);
            $table->mediumText('body');
            $table->timestamp('created_at')->nullable();
            $table->index(['online_meeting_id', 'to_seat']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_meeting_letters');
        Schema::dropIfExists('online_meeting_tasks');
        Schema::dropIfExists('online_meeting_people');
        Schema::dropIfExists('online_meetings');
    }
};
