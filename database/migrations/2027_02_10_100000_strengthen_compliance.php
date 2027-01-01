<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Complaints with a number and a time of their own, reports to the FIU that show what was sent, and the duties a law brings back every year. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table): void {
            $table->dateTime('received_at')->change();
            $table->string('number', 20)->nullable()->after('id');
            $table->dateTime('answer_by')->nullable();
            $table->dateTime('extended_at')->nullable();
            $table->string('extension_reason', 500)->nullable();
            $table->decimal('amount', 18, 2)->nullable();
            $table->foreignId('about_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('outcome', 20)->nullable();
            $table->decimal('given_back', 18, 2)->nullable();
            // The Bank asks the institution about a complaint that reached it, and waits ten days.
            $table->date('bank_asked_on')->nullable();
            $table->date('bank_answered_on')->nullable();
            $table->unique(['institution_id', 'number']);
        });
        Schema::table('str_logs', function (Blueprint $table): void {
            $table->dateTime('suspected_at')->nullable();
            $table->dateTime('filed_at')->nullable();
            $table->string('filed_reference', 80)->nullable();
        });
        Schema::create('compliance_filings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            // What was sent: a day and a client, or a month.
            $table->string('about', 120);
            $table->date('sent_on');
            $table->string('reference', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'kind', 'about']);
        });
        Schema::create('compliance_duties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('law', 255)->nullable();
            $table->unsignedSmallInteger('every_months')->default(12);
            $table->date('next_on');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('compliance_duty_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compliance_duty_id')->constrained()->cascadeOnDelete();
            $table->date('done_on');
            $table->text('note')->nullable();
            $table->json('people')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Those written before get a number in the order they came, and the time that held then.
        foreach (DB::table('complaints')->orderBy('id')->get(['id', 'institution_id', 'received_at']) as $row) {
            $year = substr((string) $row->received_at, 0, 4);
            $count = DB::table('complaints')->where('institution_id', $row->institution_id)->where('number', 'like', "CMP-{$year}-%")->count();
            DB::table('complaints')->where('id', $row->id)->update([
                'number' => sprintf('CMP-%s-%05d', $year, $count + 1),
                'answer_by' => date('Y-m-d 23:59:59', strtotime(substr((string) $row->received_at, 0, 10).' +14 days')),
            ]);
        }
        DB::table('str_logs')->update(['suspected_at' => DB::raw('created_at')]);
        DB::table('str_logs')->where('status', 'Filed')->update(['filed_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::dropIfExists('compliance_duty_records');
        Schema::dropIfExists('compliance_duties');
        Schema::dropIfExists('compliance_filings');
        Schema::table('str_logs', fn (Blueprint $table) => $table->dropColumn(['suspected_at', 'filed_at', 'filed_reference']));
        Schema::table('complaints', function (Blueprint $table): void {
            $table->dropUnique(['institution_id', 'number']);
            $table->dropConstrainedForeignId('about_user_id');
            $table->dropConstrainedForeignId('assigned_to');
            $table->dropColumn(['number', 'answer_by', 'extended_at', 'extension_reason', 'amount', 'outcome', 'given_back', 'bank_asked_on', 'bank_answered_on']);
            $table->date('received_at')->change();
        });
    }
};
