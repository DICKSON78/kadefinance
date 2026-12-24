<?php

use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Support\AppSetup;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paid subscriptions get an end date, and every institution gets the records
 * its apps start with. VICOBA money moves out of the lender's own accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unsignedTinyInteger('billing_months')->default(1)->after('price_per_month');
        });

        $this->endOpenPaidSubscriptions();
        $this->correctStatutoryRates();

        foreach (Institution::all() as $institution) {
            AppSetup::run($institution);
            $this->separateVicobaBalances($institution->id);
        }
    }

    public function down(): void
    {
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn('billing_months'));
    }

    /** Paid plans used to run forever; they now run to their next monthly anniversary. */
    private function endOpenPaidSubscriptions(): void
    {
        $open = DB::table('subscriptions')->where('status', 'Active')->where('price_per_month', '>', 0)->whereNull('end_date')->get();

        foreach ($open as $subscription) {
            $start = Carbon::parse($subscription->start_date);
            $months = 1;
            while ($start->copy()->addMonthsNoOverflow($months)->lt(today())) {
                $months++;
            }

            DB::table('subscriptions')->where('id', $subscription->id)
                ->update(['end_date' => $start->copy()->addMonthsNoOverflow($months)->toDateString()]);
        }
    }

    /** Replace the outdated rates the system itself had seeded; rates someone changed stay. */
    private function correctStatutoryRates(): void
    {
        DB::table('payroll_payheads')->where('code', 'SDL')->where('percentage_value', 4)
            ->update(['percentage_value' => 3.5, 'name' => 'SDL Employer (3.5%)']);
        DB::table('payroll_payheads')->where('code', 'WCF')->where('percentage_value', 1)
            ->update(['percentage_value' => 0.5, 'name' => 'WCF Employer (0.5%)']);

        $seeded = [[0, 270000, 0], [270000, 520000, 9], [520000, 1010000, 20], [1010000, null, 25]];

        foreach (DB::table('paye_bands')->orderBy('band_from')->get()->groupBy('institution_id') as $bands) {
            $current = $bands->map(fn ($band) => [(int) $band->band_from, $band->band_to === null ? null : (int) $band->band_to, (int) $band->rate_pct])->values()->all();

            if ($current === $seeded) {
                DB::table('paye_bands')->whereIn('id', $bands->pluck('id'))->delete();
            }
        }
    }

    /** One journal per institution moves past VICOBA postings out of 1500 and 3000. */
    private function separateVicobaBalances(int $institutionId): void
    {
        $accounts = DB::table('coas')->where('institution_id', $institutionId)->pluck('id', 'code');
        $lines = [];

        foreach (['1500' => '1520', '3000' => '2710'] as $from => $to) {
            $net = round((float) DB::table('journal_entry_lines')
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')
                ->where('journal_entries.institution_id', $institutionId)
                ->where('journal_entries.status', 'Posted')
                ->whereIn('journal_entries.reference_type', ['vicoba_meeting', 'vicoba_shareout'])
                ->where('coa_id', $accounts[$from] ?? 0)
                ->sum(DB::raw('debit - credit')), 2);

            if ($net != 0) {
                $lines[] = ['coa_id' => $accounts[$from], 'debit' => max(0, -$net), 'credit' => max(0, $net)];
                $lines[] = ['coa_id' => $accounts[$to], 'debit' => max(0, $net), 'credit' => max(0, -$net)];
            }
        }

        if ($lines === []) {
            return;
        }

        $entry = JournalEntry::create([
            'journal_no' => 'JE-'.date('Y').'-'.str_pad((JournalEntry::withoutGlobalScopes()->max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT),
            'entry_date' => today(),
            'description' => 'VICOBA group balances separated from the institution\'s own loans and capital',
            'reference_type' => 'vicoba_reclassification',
            'reference_id' => $institutionId,
            'status' => 'Posted',
            'institution_id' => $institutionId,
        ]);

        foreach ($lines as $line) {
            JournalEntryLine::create($line + ['journal_id' => $entry->id, 'memo' => 'VICOBA balance']);
        }
    }
};
