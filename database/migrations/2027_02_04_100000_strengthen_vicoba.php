<?php

use App\Services\JournalPoster;
use App\Support\ChartOfAccounts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Losses shared fairly, mistakes that can be taken back, the groups' money apart from the institution's own, and the papers the law asks for. */
return new class extends Migration
{
    private const TAKEN_BACK = ['vicoba_fund_ledger', 'vicoba_share_moves', 'vicoba_transfers'];

    public function up(): void
    {
        foreach (self::TAKEN_BACK as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->timestamp('reversed_at')->nullable();
                $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('reversal_reason')->nullable();
            });
        }
        Schema::table('vicoba_fund_ledger', function (Blueprint $table) {
            $table->string('place', 10)->default('box');
            $table->string('reference', 80)->nullable();
            $table->decimal('collateral', 18, 2)->nullable();
            $table->decimal('own_part', 18, 2)->nullable();
            $table->foreignId('loan_id')->nullable()->constrained('vicoba_loans')->nullOnDelete();
        });
        Schema::table('vicoba_share_moves', function (Blueprint $table) {
            $table->decimal('loss', 18, 2)->default(0);
            $table->foreignId('ledger_id')->nullable()->constrained('vicoba_fund_ledger')->nullOnDelete();
            $table->unsignedInteger('cycle_number')->default(1);
        });
        // A move belongs to the cycle that was running: one more than the cycles that had ended before it was written.
        DB::table('vicoba_share_outs')->orderBy('id')->each(fn (object $one) => DB::table('vicoba_share_moves')->where('group_id', $one->group_id)->where('created_at', '>', $one->created_at)->where('cycle_number', '<=', $one->cycle_number)->update(['cycle_number' => $one->cycle_number + 1]));
        foreach (['vicoba_loan_repayments', 'vicoba_fine_payments'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->foreignId('ledger_id')->nullable()->constrained('vicoba_fund_ledger')->nullOnDelete());
        }
        Schema::table('vicoba_loans', function (Blueprint $table) {
            $table->string('fund', 20)->default('loan_fund');
            $table->decimal('recovered', 18, 2)->default(0);
        });
        Schema::table('vicoba_meetings', function (Blueprint $table) {
            $table->decimal('repaid_to_social', 18, 2)->default(0);
            // The number a phone without internet gave the meeting, so that it is saved once however often it is sent.
            $table->string('device_key', 60)->nullable();
            $table->unique(['group_id', 'device_key']);
        });
        Schema::table('vicoba_share_outs', function (Blueprint $table) {
            $table->decimal('social_paid', 18, 2)->default(0);
        });
        Schema::table('vicoba_share_out_lines', fn (Blueprint $table) => $table->decimal('social', 18, 2)->default(0));
        Schema::table('groups', function (Blueprint $table) {
            $table->decimal('office_money', 18, 2)->default(0);
            $table->json('controller')->nullable();
            $table->date('reminded_for')->nullable();
            $table->string('quarter_sent', 6)->nullable();
        });
        Schema::table('clickpesa_transactions', fn (Blueprint $table) => $table->unsignedBigInteger('vicoba_loan_id')->nullable()->index());

        Schema::create('vicoba_rule_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('group_id')->constrained('groups')->cascadeOnDelete();
            $table->json('changes');
            $table->unsignedInteger('cycle_number')->default(1);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('agreed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('vicoba_control_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('group_id')->constrained('groups')->cascadeOnDelete();
            $table->string('report_no', 40);
            $table->date('from_day');
            $table->date('to_day');
            $table->string('controller_name', 160);
            $table->json('checks');
            $table->json('figures');
            $table->text('findings')->nullable();
            $table->text('advice')->nullable();
            $table->date('presented_on')->nullable();
            $table->date('settled_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Whoever could do everything in a group before keeps it.
        foreach (DB::table('role_permissions')->where('permission', 'vicoba.manage')->get() as $row) {
            DB::table('role_permissions')->insertOrIgnore(['role_id' => $row->role_id, 'module' => $row->module, 'permission' => 'vicoba.decide', 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->setApart();
    }

    /** What the groups hold leaves the institution's own cash, bank and phone accounts, in one journal for each branch. */
    private function setApart(): void
    {
        foreach (DB::table('coas')->distinct()->whereNotNull('institution_id')->pluck('institution_id') as $institutionId) {
            ChartOfAccounts::ensureFor((int) $institutionId);
        }

        $kinds = DB::table('bank_accounts')->whereNotNull('coa_id')->pluck('kind', 'coa_id');
        $held = DB::table('journal_entry_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')->join('coas', 'coas.id', '=', 'journal_entry_lines.coa_id')
            ->where('journal_entries.reference_type', 'like', 'vicoba%')->where('journal_entries.status', 'Posted')->where('coas.type', 'Asset')->whereNotIn('coas.code', ['1520', ...array_values(JournalPoster::VICOBA_PLACES)])
            ->groupBy('journal_entries.institution_id', 'journal_entries.branch_id', 'coas.id', 'coas.code')
            ->get(['journal_entries.institution_id', 'journal_entries.branch_id', 'coas.id', 'coas.code', DB::raw('SUM(journal_entry_lines.debit - journal_entry_lines.credit) as amount')]);

        foreach ($held->groupBy(fn (object $row) => $row->institution_id.'|'.$row->branch_id) as $rows) {
            $lines = [];
            foreach ($rows->filter(fn (object $row) => round((float) $row->amount, 2) != 0.0) as $row) {
                $place = match (true) {
                    $row->code === JournalPoster::BANK, ($kinds[$row->id] ?? null) === 'Bank' => 'bank',
                    $row->code === JournalPoster::MOBILE_MONEY, ($kinds[$row->id] ?? null) === 'Mobile_Money' => 'mobile',
                    default => 'box',
                };
                $amount = round((float) $row->amount, 2);
                $line = fn (string $account, ?int $coaId, float $change): array => ['account' => $account, 'override' => $coaId, 'debit' => max(0, $change), 'credit' => max(0, -$change), 'memo' => 'Money of VICOBA groups, kept apart'];
                array_push($lines, $line(JournalPoster::VICOBA_PLACES[$place], null, $amount), $line('', (int) $row->id, -$amount));
            }
            if ($lines !== []) {
                app(JournalPoster::class)->post(['type' => 'vicoba_apart', 'id' => 0, 'institution_id' => (int) $rows[0]->institution_id, 'branch_id' => $rows[0]->branch_id, 'date' => today()->toDateString(),
                    'description' => 'Money of VICOBA groups set apart from the money of the institution', 'created_by' => null, 'loan_id' => null, 'client_id' => null, 'lines' => $lines], true);
            }
        }
    }

    public function down(): void
    {
        $journals = DB::table('journal_entries')->where('reference_type', 'vicoba_apart')->pluck('id');
        DB::table('journal_entry_lines')->whereIn('journal_id', $journals)->delete();
        DB::table('journal_entries')->whereIn('id', $journals)->delete();
        DB::table('role_permissions')->where('permission', 'vicoba.decide')->delete();
        Schema::dropIfExists('vicoba_control_reports');
        Schema::dropIfExists('vicoba_rule_changes');
        Schema::table('clickpesa_transactions', function (Blueprint $table) {
            $table->dropIndex(['vicoba_loan_id']);
            $table->dropColumn('vicoba_loan_id');
        });
        Schema::table('groups', fn (Blueprint $table) => $table->dropColumn(['office_money', 'controller', 'reminded_for', 'quarter_sent']));
        Schema::table('vicoba_share_out_lines', fn (Blueprint $table) => $table->dropColumn('social'));
        Schema::table('vicoba_share_outs', fn (Blueprint $table) => $table->dropColumn('social_paid'));
        // MySQL wants an index on group_id for its foreign key before the wider one can go.
        if (! Schema::hasIndex('vicoba_meetings', 'vicoba_meetings_group_id_index')) {
            Schema::table('vicoba_meetings', fn (Blueprint $table) => $table->index('group_id', 'vicoba_meetings_group_id_index'));
        }
        Schema::table('vicoba_meetings', function (Blueprint $table) {
            $table->dropUnique(['group_id', 'device_key']);
            $table->dropColumn(['repaid_to_social', 'device_key']);
        });
        Schema::table('vicoba_loans', fn (Blueprint $table) => $table->dropColumn(['fund', 'recovered']));
        foreach (['vicoba_loan_repayments', 'vicoba_fine_payments'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('ledger_id'));
        }
        Schema::table('vicoba_share_moves', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ledger_id');
            $table->dropColumn(['loss', 'cycle_number']);
        });
        Schema::table('vicoba_fund_ledger', function (Blueprint $table) {
            $table->dropConstrainedForeignId('loan_id');
            $table->dropColumn(['place', 'reference', 'collateral', 'own_part']);
        });
        foreach (self::TAKEN_BACK as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('reversed_by');
                $table->dropColumn(['reversed_at', 'reversal_reason']);
            });
        }
    }
};
