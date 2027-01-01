<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Departments, code numbers on what is secret, and papers written and agreed to inside the office. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('about', 200)->nullable();
            $table->foreignId('head_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'name']);
        });
        Schema::create('department_user', function (Blueprint $table) {
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['department_id', 'user_id']);
        });
        Schema::table('office_cabinets', function (Blueprint $table) {
            // Departments that may open it, beside the roles.
            $table->json('departments')->nullable()->after('roles');
            $this->lock($table);
        });
        Schema::table('office_files', function (Blueprint $table) {
            // Only people of this department see the file, whoever else opens the cabinet.
            $table->foreignId('department_id')->nullable()->after('office_folder_id')->constrained()->nullOnDelete();
            $this->lock($table);
        });
        Schema::create('office_papers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->string('kind', 20);
            $table->string('title', 200);
            $table->longText('html')->nullable();
            $table->json('settings')->nullable();
            // Goes up with each save, so that two who write at once do not erase each other.
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('words')->default(0);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('from_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('to_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('shared', 20)->default('me');
            // Papers that have to be attached before it is sent, such as a passport photo.
            $table->json('needs')->nullable();
            $table->string('status', 20)->default('Draft');
            $table->unsignedSmallInteger('round')->default(0);
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->dateTime('handled_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('handled_note', 500)->nullable();
            $table->string('stamp_path')->nullable();
            $table->char('seal', 64)->nullable();
            $table->string('check_code', 12)->nullable()->unique();
            $table->foreignId('office_file_id')->nullable()->constrained()->nullOnDelete();
            $table->string('lock_code')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('saved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'number']);
            $table->index(['institution_id', 'kind', 'status']);
            $table->index(['institution_id', 'author_id']);
        });
        Schema::create('office_paper_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_paper_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('why', 120)->nullable();
            $table->string('title', 200);
            $table->longText('html')->nullable();
            $table->json('settings')->nullable();
            $table->unsignedInteger('words')->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['office_paper_id', 'id']);
        });
        Schema::create('office_paper_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_paper_id')->constrained()->cascadeOnDelete();
            // A paper that was sent back and comes again begins a new round; the old one stays to be read.
            $table->unsignedSmallInteger('round');
            $table->unsignedSmallInteger('position');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('as', 120)->nullable();
            $table->string('status', 20)->default('Waiting');
            $table->dateTime('began_at')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->string('note', 1000)->nullable();
            $table->string('name', 150)->nullable();
            $table->string('title', 150)->nullable();
            $table->string('signature_path')->nullable();
            $table->char('seal', 64)->nullable();
            $table->timestamps();
            $table->unique(['office_paper_id', 'round', 'position']);
            $table->index(['institution_id', 'user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('office_paper_steps');
        Schema::dropIfExists('office_paper_versions');
        Schema::dropIfExists('office_papers');
        Schema::table('office_files', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('locked_by');
            $table->dropColumn('lock_code');
        });
        Schema::table('office_cabinets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('locked_by');
            $table->dropColumn(['departments', 'lock_code']);
        });
        Schema::dropIfExists('department_user');
        Schema::dropIfExists('departments');
    }

    /** The code number is kept only as a hash. */
    private function lock(Blueprint $table): void
    {
        $table->string('lock_code')->nullable();
        $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
    }
};
