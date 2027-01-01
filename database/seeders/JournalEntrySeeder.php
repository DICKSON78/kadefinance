<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class JournalEntrySeeder extends Seeder
{
    public function run(): void
    {
        if (JournalEntry::where('reference_type', 'sample')->exists()) {
            $this->command?->warn('Sample journals already seeded; skipping.');

            return;
        }

        $institutionId = Institution::where('code', 'KDL')->value('id');
        $user = User::where('institution_id', $institutionId)->orderBy('id')->first();
        if (! $user) {
            return;
        }
        $cash = Coa::where('institution_id', $institutionId)->where('code', '1000')->value('id');
        $loansPortfolio = Coa::where('institution_id', $institutionId)->where('code', '1500')->value('id');
        $shareCapital = Coa::where('institution_id', $institutionId)->where('code', '3000')->value('id');
        $savingsLiability = Coa::where('institution_id', $institutionId)->where('code', '2000')->value('id');
        $interestIncome = Coa::where('institution_id', $institutionId)->where('code', '4000')->value('id');
        $penaltyIncome = Coa::where('institution_id', $institutionId)->where('code', '4100')->value('id');
        $salaries = Coa::where('institution_id', $institutionId)->where('code', '5100')->value('id');
        $rent = Coa::where('institution_id', $institutionId)->where('code', '5300')->value('id');
        $utilities = Coa::where('institution_id', $institutionId)->where('code', '5400')->value('id');

        $loans = DB::table('loans')->where('institution_id', $institutionId)->pluck('id');
        $disbursed = (float) DB::table('loans')->where('institution_id', $institutionId)->whereIn('status', ['Disbursed', 'Active', 'Paid'])->where('disbursed_amount', '>', 0)->sum('disbursed_amount');
        $repayPrincipal = (float) DB::table('loan_repayments')->whereIn('loan_id', $loans)->sum('principal');
        $repayInterest = (float) DB::table('loan_repayments')->whereIn('loan_id', $loans)->sum('interest');
        $repayPenalty = (float) DB::table('loan_repayments')->whereIn('loan_id', $loans)->sum('penalty');
        $savingsBalance = (float) DB::table('savings_accounts')->where('institution_id', $institutionId)->sum('balance');
        $repayTotal = $repayPrincipal + $repayInterest + $repayPenalty;

        $entries = [
            // 1. Capital injection
            [
                'entry_date' => '2026-01-02',
                'description' => 'Mchango wa wanachama (Share Capital)',
                'lines' => [
                    [$cash, 20000000, 0, 'Denari za taslimu'],
                    [$shareCapital, 0, 20000000, 'Capital injection'],
                ],
            ],
            // 2. Loan disbursements
            [
                'entry_date' => '2026-03-31',
                'description' => 'Utokezaji wa mikopo (disbursements)',
                'lines' => [
                    [$loansPortfolio, round($disbursed, 2), 0, 'Mikopo iliyotolewa'],
                    [$cash, 0, round($disbursed, 2), 'Cash out'],
                ],
            ],
            // 3. Repayments received
            [
                'entry_date' => '2026-06-30',
                'description' => 'Malipo ya mikopo yaliyopokelewa',
                'lines' => array_filter([
                    [$cash, round($repayTotal, 2), 0, 'Mapokezi ya malipo'],
                    [$loansPortfolio, 0, round($repayPrincipal, 2), 'Kupunguza mlo wa mkopo'],
                    [$interestIncome, 0, round($repayInterest, 2), 'Riba ya mkopo'],
                    $repayPenalty > 0 ? [$penaltyIncome, 0, round($repayPenalty, 2), 'Adhabu za kuchelewa'] : null,
                ]),
            ],
            // 4. Savings deposits received
            [
                'entry_date' => '2026-07-31',
                'description' => 'Amana za akiba zilizopokelewa',
                'lines' => [
                    [$cash, round($savingsBalance, 2), 0, 'Amana za akiba'],
                    [$savingsLiability, 0, round($savingsBalance, 2), 'Madai ya wateja akiba'],
                ],
            ],
            // 5. Operating expenses
            [
                'entry_date' => '2026-08-31',
                'description' => 'Gharama za uendeshaji za kipindi',
                'lines' => [
                    [$salaries, 1500000, 0, 'Mishahara'],
                    [$rent, 400000, 0, 'Kodi ya ofisi'],
                    [$utilities, 250000, 0, 'Umeme na maji'],
                    [$cash, 0, 2150000, 'Malipo ya cash'],
                ],
            ],
        ];

        DB::transaction(function () use ($entries, $user, $institutionId) {
            foreach ($entries as $data) {
                $entry = JournalEntry::create([
                    'journal_no' => 'JE-'.date('Y').'-'.str_pad((JournalEntry::max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT),
                    'entry_date' => $data['entry_date'],
                    'description' => $data['description'],
                    'reference_type' => 'sample',
                    'status' => 'Posted',
                    'created_by' => $user?->id,
                    'approved_by' => $user?->id,
                    'approved_at' => now(),
                    'institution_id' => $institutionId,
                ]);

                foreach ($data['lines'] as [$coaId, $debit, $credit, $memo]) {
                    JournalEntryLine::create([
                        'journal_id' => $entry->id,
                        'coa_id' => $coaId,
                        'debit' => (int) $debit,
                        'credit' => (int) $credit,
                        'memo' => $memo,
                    ]);
                }

                AuditLog::create([
                    'user_id' => $user?->id,
                    'username' => $user?->username ?? 'system',
                    'action' => 'POST',
                    'entity_type' => 'JournalEntry',
                    'entity_id' => $entry->id,
                    'entity_code' => $entry->journal_no,
                    'summary' => 'Posted sample journal: '.$data['description'],
                    'institution_id' => $institutionId,
                ]);
            }
        });

        $this->command?->info('Sample journal entries seeded and posted.');
    }
}
