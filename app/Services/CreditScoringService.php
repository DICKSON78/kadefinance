<?php

namespace App\Services;

use App\Models\Client;
use App\Models\CreditScore;
use App\Models\Loan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CreditScoringService
{
    public const BANDS = [
        ['min' => 80, 'max' => 100, 'rating' => 'Prime',        'class' => 'green'],
        ['min' => 65, 'max' => 79,  'rating' => 'Acceptable',   'class' => 'teal'],
        ['min' => 46, 'max' => 64,  'rating' => 'Watch',        'class' => 'amber'],
        ['min' => 0,  'max' => 45,  'rating' => 'High_Risk',    'class' => 'red'],
    ];

    public function band(int $score): array
    {
        foreach (self::BANDS as $b) {
            if ($score >= $b['min'] && $score <= $b['max']) {
                return $b;
            }
        }
        return self::BANDS[3];
    }

    public function assess(Client $client, ?Loan $target = null): array
    {
        $factors = [];
        $total = 0;

        // 1. Repayment history (35pts)
        $loans = $client->loans()->get();
        $totalRepaid = $client->loans()->with('repayments')->get()
            ->sum(fn($l) => $l->repayments->sum('amount'));
        $scheduledGross = $nScheduled = 0;
        foreach ($loans as $l) {
            $sum = $l->schedules()->sum('principal');
            $scheduledGross += $sum;
            $nScheduled += $l->schedules()->count();
        }
        $repayRatio = $scheduledGross > 0 ? min(1.0, $totalRepaid / $scheduledGross) : 0.0;
        $repayPts = round(35 * $repayRatio);
        $total += 35 * $repayRatio;
        $factors[] = [
            'key' => 'repayment_history',
            'label' => 'Repayment history',
            'detail' => $nScheduled === 0
                ? 'No repayment schedule yet on record'
                : number_format($repayRatio * 100, 1) . '% repaid of ' . number_format($scheduledGross, 0) . ' TZS expected (' . $nScheduled . ' instalments)',
            'points' => $repayPts,
            'max' => 35,
        ];

        // 2. Current standing (15pts): overdue exposure on active loans
        $active = $client->activeLoans()->get();
        $overdueBal = 0;
        $worstDpd = 0;
        foreach ($active as $l) {
            $ob = max(0, $l->daysOverdue() > 0 ? $l->schedules()
                ->whereIn('status', ['Pending', 'Partially_Paid'])
                ->where('due_date', '<', now()->toDateString())
                ->sum('balance') : 0);
            $overdueBal += $ob;
            $worstDpd = max($worstDpd, $l->daysOverdue());
        }
        $activeBal = $active->sum('outstandingBalance');
        $standingRatio = $activeBal > 0 ? max(0.0, 1 - ($overdueBal / $activeBal)) : 1.0;
        if ($worstDpd < 0) { $worstDpd = 0; }
        $standingPts = round(15 * $standingRatio);
        $total += 15 * $standingRatio;
        $factors[] = [
            'key' => 'current_standing',
            'label' => 'Current loan standing',
            'detail' => $active->count() === 0
                ? 'No active loan exposure'
                : number_format($activeBal, 0) . ' TZS outstanding, ' . number_format($overdueBal, 0) . ' TZS overdue (worst ' . max(0, $worstDpd) . ' days late)',
            'points' => $standingPts,
            'max' => 15,
        ];

        // 3. Savings behaviour (20pts)
        $accounts = $client->savingsAccounts()->where('status', 'Active')->get();
        $savBal = $accounts->sum('balance');
        $deposits = DB::table('savings_transactions')
            ->whereIn('savings_account_id', $accounts->pluck('id'))
            ->where('type', 'Deposit')
            ->count();
        $savPts = $savBal >= 1000000 ? 20 : ($savBal >= 500000 ? 15 : ($savBal >= 100000 ? 10 : ($savBal > 0 ? 5 : 0)));
        $total += $savPts;
        $factors[] = [
            'key' => 'savings_history',
            'label' => 'Savings culture',
            'detail' => number_format($savBal, 0) . ' TZS saved across ' . $accounts->count() . ' active account(s), ' . $deposits . ' deposits recorded',
            'points' => $savPts,
            'max' => 20,
        ];

        // 4. Relationship & loyalty (10pts)
        $relDays = max(0, now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($client->created_at)->startOfDay()));
        $relPts = $relDays >= 365 ? 10 : ($relDays >= 180 ? 8 : ($relDays >= 90 ? 5 : ($relDays >= 30 ? 3 : 1)));
        $total += $relPts;
        $factors[] = [
            'key' => 'relationship',
            'label' => 'Relationship / loyalty',
            'detail' => 'Client since ' . \Carbon\Carbon::parse($client->created_at)->format('M Y') . ' (' . $relDays . ' days), ' . $loans->count() . ' loan(s) in history',
            'points' => $relPts,
            'max' => 10,
        ];

        // 5. Savings-group / VICOBA participation (10pts)
        $vicoba = $client->groups()->where('is_vicoba', true)->get();
        $vicobaShares = $vicoba->sum(fn($g) => (float) $g->pivot->share_capital);
        $vicobaPts = $vicobaShares > 0 ? 10 : ($vicoba->count() > 0 ? 5 : 0);
        $total += $vicobaPts;
        $factors[] = [
            'key' => 'vicoba',
            'label' => 'VICOBA participation',
            'detail' => $vicoba->count() === 0
                ? 'Not a member of any VICOBA'
                : 'Member of ' . $vicoba->count() . ' VICOBA group(s) with ' . number_format($vicobaShares, 0) . ' TZS share capital',
            'points' => $vicobaPts,
            'max' => 10,
        ];

        // 6. Group / social support (10pts)
        $groups = $client->groups()->get();
        $lead = $groups->first(fn($g) => in_array($g->pivot->role, ['Chairperson', 'Treasurer', 'Secretary', 'Leader'], true));
        $grpPts = $lead ? 10 : ($groups->count() >= 2 ? 8 : ($groups->count() === 1 ? 5 : 0));
        $total += $grpPts;
        $factors[] = [
            'key' => 'group_support',
            'label' => 'Group / social support',
            'detail' => $groups->count() . ' group membership(s)' . ($lead ? ', holds ' . $lead->pivot->role . ' role' : ''),
            'points' => $grpPts,
            'max' => 10,
        ];

        $score = (int) round($total);

        // Overrides (hard rules / early-warning)
        $flags = [];
        if ($worstDpd > 90) {
            $score = min($score, 25);
            $flags[] = 'Active loan more than 90 days past due — mandatory referral.';
        } elseif ($worstDpd > 30) {
            $score = min($score, 45);
            $flags[] = 'Active loan more than 30 days past due — review required.';
        }
        if ($overdueBal > 0 && $activeBal > 0 && $overdueBal / $activeBal > 0.5) {
            $flags[] = 'More than half of outstanding balance is overdue.';
        }
        if ($active->count() >= 3) {
            $flags[] = 'Client holds ' . $active->count() . ' concurrent active loans — concentration risk.';
        }

        $band = $this->band($score);
        $recommendation = $score >= 65
            ? 'Recommend proceeding with the application under normal terms.'
            : ($score >= 46
                ? 'Proceed conditionally — require a guarantor and/or security, charge stricter terms.'
                : 'Refer to the credit committee. Application should be declined or fully secured.');

        return [
            'client_id' => $client->id,
            'loan_id' => $target?->id,
            'score' => $score,
            'rating' => $band['rating'],
            'rating_class' => $band['class'],
            'factors' => $factors,
            'flags' => $flags,
            'recommendation' => $recommendation,
            'computed_at' => now()->toDateTimeString(),
        ];
    }

    public function assessAndStore(Client $client, ?Loan $target = null, string $source = 'scorecard'): CreditScore
    {
        $data = $this->assess($client, $target);
        $row = CreditScore::create([
            'institution_id' => $client->institution_id,
            'client_id' => $client->id,
            'loan_id' => $target?->id,
            'score' => $data['score'],
            'rating' => $data['rating'],
            'factors' => (object) [
                'items' => $data['factors'],
                'flags' => $data['flags'],
            ],
            'summary' => $data['recommendation'],
            'source' => $source,
            'generated_by' => Auth::id(),
        ]);
        return $row;
    }

    // Early-warning watchlist: active loans sliding toward default.
    public function watchlist(): array
    {
        return Loan::query()
            ->whereIn('status', ['Disbursed', 'Active'])
            ->whereHas('schedules', fn($q) => $q
                ->whereIn('status', ['Pending', 'Partially_Paid'])
                ->where('due_date', '<', now()->toDateString()))
            ->with(['client', 'product'])
            ->get()
            ->map(function ($loan) {
                $dpd = $loan->daysOverdue();
                $overdue = $loan->schedules()
                    ->whereIn('status', ['Pending', 'Partially_Paid'])
                    ->where('due_date', '<', now()->toDateString())
                    ->sum('balance');
                $latest = CreditScore::where('client_id', $loan->client_id)
                    ->latest('id')->first();
                return (object) [
                    'loan' => $loan,
                    'dpd' => $dpd,
                    'overdue' => $overdue,
                    'score' => $latest,
                ];
            })
            ->sortByDesc(fn($w) => $w->dpd)
            ->values()
            ->all();
    }

    public function makeCsv(array $watchlist): string
    {
        $rows = [];
        $rows[] = ['Loan No', 'Client No', 'Client Name', 'Product', 'Principal (TZS)', 'Outstanding (TZS)', 'Overdue (TZS)', 'Days Past Due', 'AI Score', 'AI Rating'];
        foreach ($watchlist as $w) {
            $rows[] = [
                $w->loan->loan_no,
                $w->loan->client->client_no ?? '',
                $w->loan->client->full_name ?? '',
                $w->loan->product->name ?? '',
                number_format($w->loan->principal, 0),
                number_format($w->loan->outstandingBalance, 0),
                number_format($w->overdue, 0),
                $w->dpd,
                $w->score?->score ?? '',
                $w->score?->rating ?? 'Not_Assessed',
            ];
        }
        $csv = fopen('php://temp', 'r+');
        foreach ($rows as $r) {
            fputcsv($csv, $r);
        }
        rewind($csv);
        return stream_get_contents($csv);
    }
}