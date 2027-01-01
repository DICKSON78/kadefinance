<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The cabinets of the office: folders, files, letters that came in, and who took a paper out. Meetings held in one place are kept too. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_meetings', function (Blueprint $table) {
            // Written only for a meeting held face to face.
            $table->string('place', 120)->nullable()->after('title');
        });
        Schema::create('office_cabinets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('about', 200)->nullable();
            $table->string('icon', 40)->default('ph-archive');
            // Codes of the roles that may open it. Empty means everybody of the staff.
            $table->json('roles')->nullable();
            $table->unsignedSmallInteger('place')->default(0);
            $table->timestamps();
            $table->unique(['institution_id', 'name']);
        });
        Schema::create('office_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_cabinet_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->timestamps();
            $table->unique(['office_cabinet_id', 'name']);
        });
        Schema::create('office_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_cabinet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_folder_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 30);
            $table->string('kind', 20);
            $table->string('title', 200);
            $table->string('party', 150)->nullable();
            $table->string('their_ref', 80)->nullable();
            $table->date('dated_on')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->decimal('amount', 18, 2)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('payroll_employees')->nullOnDelete();
            $table->string('kept_at', 150)->nullable();
            $table->boolean('is_secret')->default(false);
            $table->date('keep_until')->nullable();
            $table->text('notes')->nullable();
            // Letters that came in.
            $table->date('came_on')->nullable();
            $table->date('answer_by')->nullable();
            $table->dateTime('answered_at')->nullable();
            $table->string('answer', 255)->nullable();
            // Contracts that ended before their day, or were let go.
            $table->dateTime('closed_at')->nullable();
            $table->string('close_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('delete_reason')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->unique(['institution_id', 'number']);
            $table->index(['institution_id', 'kind', 'ends_on']);
            $table->index(['institution_id', 'answer_by']);
        });
        Schema::create('office_file_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_file_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('reason')->nullable();
            $table->dateTime('taken_at');
            $table->date('back_by');
            $table->dateTime('returned_at')->nullable();
            $table->foreignId('given_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'returned_at', 'back_by']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('office_file_loans');
        Schema::dropIfExists('office_files');
        Schema::dropIfExists('office_folders');
        Schema::dropIfExists('office_cabinets');
        Schema::table('online_meetings', fn (Blueprint $table) => $table->dropColumn('place'));
    }
};
