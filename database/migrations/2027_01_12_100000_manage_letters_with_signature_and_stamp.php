<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('signature_path')->nullable();
            $table->string('signature_title', 120)->nullable()->comment('What stands under the name on a letter');
        });
        Schema::table('letter_templates', function (Blueprint $table): void {
            $table->longText('body')->change();
            $table->boolean('is_html')->default(false);
            $table->foreignId('signer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('signs_itself')->default(false)->comment('The signer agreed that unchanged letters carry their signature at once');
        });
        Schema::table('letters', function (Blueprint $table): void {
            $table->foreignId('client_id')->nullable()->change();
            $table->longText('body')->change();
            $table->boolean('is_html')->default(false);
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('to_name')->nullable();
            $table->string('to_address', 500)->nullable();
            $table->string('to_email')->nullable();
            $table->string('copies_to', 500)->nullable();
            $table->string('status', 12)->default('Draft')->comment('Draft, Waiting, Signed or Cancelled');
            $table->foreignId('signer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable()->comment('Why it was sent back or cancelled');
            // What the signature looked like that day, whatever changes later.
            $table->string('signer_name')->nullable();
            $table->string('signer_title')->nullable();
            $table->string('signature_path')->nullable();
            $table->string('stamp_path')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->string('seal', 64)->nullable()->comment('Hash of what was signed');
            $table->string('check_code', 16)->nullable()->unique();
            $table->index(['institution_id', 'status']);
        });
        DB::statement('update letters set branch_id = (select branch_id from clients where clients.id = letters.client_id)');
        // The page itself closes a letter now, above the signature; closing words in the text would stand there twice.
        foreach (['letter_templates', 'letters'] as $name) {
            foreach (DB::table($name)->where('body', 'like', '%Yours faithfully,%')->get(['id', 'body']) as $row) {
                DB::table($name)->where('id', $row->id)->update(['body' => preg_replace('/\\s*Yours faithfully,\\R[^\\r\\n]*\\s*$/', '', $row->body)]);
            }
        }
    }

    public function down(): void
    {
        DB::table('letters')->whereNull('client_id')->delete();
        Schema::table('letters', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('signer_id');
            $table->dropConstrainedForeignId('branch_id');
            $table->dropUnique(['check_code']);
            $table->index('institution_id', 'letters_institution_id_foreign_index');
            $table->dropIndex(['institution_id', 'status']);
            $table->dropColumn(['is_html', 'to_name', 'to_address', 'to_email', 'copies_to', 'status', 'note', 'signer_name', 'signer_title', 'signature_path', 'stamp_path', 'signed_at', 'seal', 'check_code']);
        });
        Schema::table('letters', fn (Blueprint $table) => $table->foreignId('client_id')->nullable(false)->change());
        Schema::table('letter_templates', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('signer_id');
            $table->dropColumn(['is_html', 'signs_itself']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['signature_path', 'signature_title']));
    }
};
