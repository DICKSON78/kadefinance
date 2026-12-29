<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Attendance, fines owed, loan requests, share changes, bank and phone money, share-out records and group papers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->decimal('bank_money', 18, 2)->default(0);
            $table->decimal('mobile_money', 18, 2)->default(0);
            $table->decimal('borrowed', 18, 2)->default(0);
            $table->json('constitution')->nullable();
            $table->unsignedBigInteger('changed_after_meeting_id')->nullable();
        });
        Schema::table('group_members', function (Blueprint $table) {
            $table->date('left_at')->nullable();
        });
        Schema::table('vicoba_meetings', function (Blueprint $table) {
            $table->unsignedInteger('cycle_number')->default(1);
            $table->string('fines_to', 20)->default('social_fund');
            $table->string('place')->nullable();
            $table->text('agenda')->nullable();
            $table->text('minutes')->nullable();
            $table->decimal('cash_expected', 18, 2)->nullable();
            $table->decimal('cash_counted', 18, 2)->nullable();
        });
        Schema::table('vicoba_fund_ledger', function (Blueprint $table) {
            $table->string('fund', 20)->default('loan_fund');
            $table->string('category', 60)->nullable();
            $table->date('happened_on')->nullable();
            $table->unsignedInteger('cycle_number')->default(1);
            $table->index(['group_id', 'happened_on']);
        });
        Schema::table('vicoba_loans', function (Blueprint $table) {
            $table->decimal('interest_paid', 18, 2)->default(0);
            $table->decimal('written_off', 18, 2)->default(0);
            $table->string('purpose')->nullable();
            $table->json('guarantors')->nullable();
        });
        Schema::table('vicoba_loan_repayments', function (Blueprint $table) {
            $table->decimal('interest', 18, 2)->default(0);
        });

        $owned = function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('group_id')->constrained('groups')->cascadeOnDelete();
        };

        Schema::create('vicoba_attendances', function (Blueprint $table) use ($owned) {
            $owned($table);
            $table->foreignId('meeting_id')->constrained('vicoba_meetings')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('group_members')->cascadeOnDelete();
            $table->string('status', 20);
            $table->timestamps();
            $table->unique(['meeting_id', 'member_id']);
        });
        Schema::create('vicoba_fines', function (Blueprint $table) use ($owned) {
            $owned($table);
            $table->foreignId('member_id')->constrained('group_members')->cascadeOnDelete();
            $table->foreignId('meeting_id')->nullable()->constrained('vicoba_meetings')->nullOnDelete();
            $table->string('reason', 120);
            $table->decimal('amount', 18, 2);
            $table->decimal('paid', 18, 2)->default(0);
            $table->string('status', 20)->default('Open');
            $table->date('fined_on');
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['group_id', 'status']);
        });
        Schema::create('vicoba_fine_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fine_id')->constrained('vicoba_fines')->cascadeOnDelete();
            $table->foreignId('meeting_id')->nullable()->constrained('vicoba_meetings')->nullOnDelete();
            $table->decimal('amount', 18, 2);
            $table->date('paid_on');
            $table->timestamps();
        });
        Schema::create('vicoba_loan_requests', function (Blueprint $table) use ($owned) {
            $owned($table);
            $table->foreignId('member_id')->constrained('group_members')->cascadeOnDelete();
            $table->decimal('amount', 18, 2);
            $table->unsignedInteger('weeks');
            $table->string('purpose')->nullable();
            $table->json('guarantors')->nullable();
            $table->string('status', 20)->default('Waiting');
            $table->date('requested_on');
            $table->string('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('loan_id')->nullable()->constrained('vicoba_loans')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['group_id', 'status']);
        });
        Schema::create('vicoba_share_moves', function (Blueprint $table) use ($owned) {
            $owned($table);
            $table->foreignId('member_id')->constrained('group_members')->cascadeOnDelete();
            $table->foreignId('to_member_id')->nullable()->constrained('group_members')->nullOnDelete();
            $table->string('type', 20)->comment('Withdrawn, Given, Used');
            $table->decimal('amount', 18, 2);
            $table->date('moved_on');
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('vicoba_transfers', function (Blueprint $table) use ($owned) {
            $owned($table);
            $table->string('from_place', 10);
            $table->string('to_place', 10);
            $table->decimal('amount', 18, 2);
            $table->date('moved_on');
            $table->string('reference', 80)->nullable();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('vicoba_terms', function (Blueprint $table) use ($owned) {
            $owned($table);
            $table->foreignId('member_id')->constrained('group_members')->cascadeOnDelete();
            $table->string('role', 40);
            $table->date('started_on');
            $table->date('ended_on')->nullable();
            $table->timestamps();
        });
        Schema::create('vicoba_share_outs', function (Blueprint $table) use ($owned) {
            $owned($table);
            $table->string('share_out_no', 60);
            $table->unsignedInteger('cycle_number');
            $table->date('shared_on');
            $table->decimal('shares', 18, 2);
            $table->decimal('used_for_debts', 18, 2)->default(0);
            $table->decimal('profit', 18, 2);
            $table->decimal('paid', 18, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('vicoba_share_out_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('share_out_id')->constrained('vicoba_share_outs')->cascadeOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('group_members')->nullOnDelete();
            $table->string('member_name');
            $table->decimal('shares', 18, 2);
            $table->decimal('used_for_debts', 18, 2)->default(0);
            $table->decimal('profit', 18, 2);
            $table->decimal('paid', 18, 2);
        });

        $this->fill();
    }

    /** What the old records already say, put in the new columns. */
    private function fill(): void
    {
        $cycles = DB::table('groups')->where('is_vicoba', true)->get(['id', 'cycle_number', 'cycle_started_at']);
        foreach ($cycles as $group) {
            $cycle = max(1, (int) $group->cycle_number);
            $before = max(1, $cycle - 1);
            DB::table('vicoba_meetings')->where('group_id', $group->id)->update(['cycle_number' => $cycle]);
            if ($group->cycle_started_at && $cycle > 1) {
                DB::table('vicoba_meetings')->where('group_id', $group->id)->whereDate('meeting_date', '<', $group->cycle_started_at)->update(['cycle_number' => $before]);
            }
        }

        $meetings = DB::table('vicoba_meetings')->get(['id', 'meeting_date', 'cycle_number'])->keyBy('id');
        $cycles = $cycles->keyBy('id');
        $socialCorrections = DB::table('journal_entries')->join('journal_entry_lines', 'journal_entry_lines.journal_id', '=', 'journal_entries.id')->join('coas', 'coas.id', '=', 'journal_entry_lines.coa_id')
            ->where('journal_entries.reference_type', 'vicoba_adjustment')->where('coas.code', '2700')->pluck('journal_entries.reference_id')->flip();

        DB::table('vicoba_fund_ledger')->orderBy('id')->each(function (object $row) use ($meetings, $cycles, $socialCorrections): void {
            $meeting = $meetings->get($row->meeting_id);
            $group = $cycles->get($row->group_id);
            $day = $meeting->meeting_date ?? substr((string) $row->created_at, 0, 10);
            $cycle = max(1, (int) ($group->cycle_number ?? 1));
            DB::table('vicoba_fund_ledger')->where('id', $row->id)->update([
                'fund' => in_array($row->type, ['Social_Fund', 'Social_Fund_Out', 'Fine'], true) || ($row->type === 'Adjustment' && $socialCorrections->has($row->id)) ? 'social_fund' : 'loan_fund',
                'happened_on' => $day ?: null,
                'cycle_number' => $meeting->cycle_number ?? ($group?->cycle_started_at && $day < substr((string) $group->cycle_started_at, 0, 10) ? max(1, $cycle - 1) : $cycle),
            ]);
        });

        DB::table('vicoba_loans')->orderBy('id')->each(function (object $loan): void {
            $paid = $interestSoFar = 0.0;
            foreach (DB::table('vicoba_loan_repayments')->where('loan_id', $loan->id)->orderBy('id')->get(['id', 'amount']) as $payment) {
                $paid += (float) $payment->amount;
                $interest = $loan->total_payable > 0 ? round($paid * $loan->interest_amount / $loan->total_payable, 2) : 0.0;
                DB::table('vicoba_loan_repayments')->where('id', $payment->id)->update(['interest' => round($interest - $interestSoFar, 2)]);
                $interestSoFar = $interest;
            }
            DB::table('vicoba_loans')->where('id', $loan->id)->update(['interest_paid' => $interestSoFar]);
        });

        $now = now();
        foreach (DB::table('group_members')->join('groups', 'groups.id', '=', 'group_members.group_id')->where('groups.is_vicoba', true)->whereNotIn('group_members.role', ['Member', ''])->whereNotNull('group_members.role')
            ->get(['group_members.id', 'group_members.group_id', 'group_members.role', 'group_members.joined_at', 'group_members.created_at', 'groups.institution_id']) as $leader) {
            DB::table('vicoba_terms')->insert(['institution_id' => $leader->institution_id, 'group_id' => $leader->group_id, 'member_id' => $leader->id, 'role' => $leader->role,
                'started_on' => $leader->joined_at ?? substr((string) ($leader->created_at ?? $now), 0, 10), 'created_at' => $now, 'updated_at' => $now]);
        }

        $this->pastShareOuts();
    }

    /** Earlier share-outs are known only from the fund ledger, under their number at the start of the note. */
    private function pastShareOuts(): void
    {
        $names = DB::table('group_members')->join('clients', 'clients.id', '=', 'group_members.client_id')->get(['group_members.id', 'clients.first_name', 'clients.last_name'])
            ->mapWithKeys(fn (object $member) => [$member->id => trim($member->first_name.' '.$member->last_name)]);
        $entries = DB::table('vicoba_fund_ledger')->where('type', 'Share_Out')->orderBy('id')->get()->groupBy(fn (object $row) => $row->group_id.'|'.strtok((string) $row->note, ' '));

        foreach ($entries as $rows) {
            $first = $rows->first();
            $no = strtok((string) $first->note, ' ') ?: 'SO';
            $shares = (float) $rows->whereNotNull('member_id')->sum('amount');
            $profit = (float) $rows->whereNull('member_id')->sum('amount');
            $cycle = (int) (preg_match('/-(\d+)$/', $no, $found) ? $found[1] : $first->cycle_number);
            $id = DB::table('vicoba_share_outs')->insertGetId(['institution_id' => $first->institution_id, 'group_id' => $first->group_id, 'share_out_no' => $no, 'cycle_number' => max(1, $cycle),
                'shared_on' => substr((string) ($first->created_at ?? now()), 0, 10), 'shares' => $shares, 'profit' => $profit, 'paid' => $shares + $profit, 'created_at' => $first->created_at, 'updated_at' => $first->created_at]);
            foreach ($rows->whereNotNull('member_id') as $row) {
                DB::table('vicoba_share_out_lines')->insert(['share_out_id' => $id, 'member_id' => $row->member_id, 'member_name' => $names[$row->member_id] ?? 'Member', 'shares' => $row->amount, 'profit' => 0, 'paid' => $row->amount]);
            }
        }
    }

    public function down(): void
    {
        foreach (['vicoba_share_out_lines', 'vicoba_share_outs', 'vicoba_terms', 'vicoba_transfers', 'vicoba_share_moves', 'vicoba_loan_requests', 'vicoba_fine_payments', 'vicoba_fines', 'vicoba_attendances'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('vicoba_loan_repayments', fn (Blueprint $table) => $table->dropColumn('interest'));
        Schema::table('vicoba_loans', fn (Blueprint $table) => $table->dropColumn(['interest_paid', 'written_off', 'purpose', 'guarantors']));
        // MySQL wants an index on group_id for its foreign key before the wider one can go.
        if (! Schema::hasIndex('vicoba_fund_ledger', 'vicoba_fund_ledger_group_id_index')) {
            Schema::table('vicoba_fund_ledger', fn (Blueprint $table) => $table->index('group_id', 'vicoba_fund_ledger_group_id_index'));
        }
        Schema::table('vicoba_fund_ledger', function (Blueprint $table) {
            $table->dropIndex(['group_id', 'happened_on']);
            $table->dropColumn(['fund', 'category', 'happened_on', 'cycle_number']);
        });
        Schema::table('vicoba_meetings', fn (Blueprint $table) => $table->dropColumn(['cycle_number', 'fines_to', 'place', 'agenda', 'minutes', 'cash_expected', 'cash_counted']));
        Schema::table('group_members', fn (Blueprint $table) => $table->dropColumn('left_at'));
        Schema::table('groups', fn (Blueprint $table) => $table->dropColumn(['bank_money', 'mobile_money', 'borrowed', 'constitution', 'changed_after_meeting_id']));
    }
};
