<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What keeps a borrower from owing more than is safe: a limit over all loans together, a rest between
 * loans, a ladder of amounts for those who come back, collateral that covers the loan, and savings behind it.
 */
class LendingLimits
{
    public const SETTING = 'lending_limits';

    private const START = ['client_limit' => null, 'cure_days' => 7, 'types' => [], 'notice_days' => 14, 'recovery_costs' => 'The Lender adds no recovery fee of its own. Costs of a court, an auctioneer or a valuer are claimed from the Borrower only as the law allows.'];

    public function __construct(private readonly CollateralCover $cover, private readonly Guarantees $guarantees) {}

    /** @return array{client_limit: float|null, cure_days: int, types: array<int, array{share?: float, days?: int}>, notice_days: int, recovery_costs: string} */
    public static function settings(int $institutionId): array
    {
        return [...self::START, ...(json_decode((string) InstitutionSetting::getValue($institutionId, self::SETTING), true) ?: [])];
    }

    public function limitOf(Client $client): ?float
    {
        $limit = $client->loan_limit ?? self::settings((int) $client->institution_id)['client_limit'];

        return $limit === null ? null : (float) $limit;
    }

    /** Principal the borrower owes, alone or together with others, on running loans, and what is approved but not paid out yet. */
    public function owedBy(Client $client, ?Loan $except = null): float
    {
        return round(Loan::withoutGlobalScopes()->where(fn ($query) => $query->where('client_id', $client->id)->orWhereIn('id', DB::table('loan_co_borrowers')->where('client_id', $client->id)->select('loan_id')))->whereIn('status', ['Approved', 'Disbursed', 'Active'])
            ->when($except, fn ($query) => $query->whereNotIn('id', array_filter([$except->id, $except->refinances_loan_id])))->get()
            // Parts still to be paid out are promised already.
            ->sum(fn (Loan $loan) => $loan->status === 'Approved' ? (float) $loan->approved_amount : $loan->outstanding_principal + (float) $loan->payouts()->withoutGlobalScopes()->whereNull('paid_on')->sum('amount')), 2);
    }

    /**
     * What stands in the way of a loan of this size, in words. Nothing means it may go on.
     *
     * @return list<string>
     */
    public function problems(Loan $loan, float $amount): array
    {
        $client = $loan->client;
        $product = $loan->product;
        if (! $client || ! $product) {
            return [];
        }
        $money = fn (float $value): string => 'TZS '.number_format($value);
        $problems = [];

        if ($loan->credit_line_id && $stop = app(CreditLines::class)->whyNotDraw($loan->creditLine, $amount, $loan)) {
            $problems[] = $stop;
        }
        $said = app(DecisionRules::class)->about($loan, $amount);
        array_push($problems, ...$said['refuse'], ...$said['refer']);
        if ($product->min_score && ($score = app(CreditScoringService::class)->assess($client, $loan)['score']) < $product->min_score) {
            $problems[] = "The score is {$score}. {$product->name} asks for {$product->min_score}.";
        }
        if ($product->bureau_days !== null && ! $client->bureauReports()->whereDate('reported_on', '>=', today()->subDays($product->bureau_days))->exists()) {
            $problems[] = "{$product->name} needs a credit bureau report not older than {$product->bureau_days} days.";
        }
        if (DecisionRules::settings((int) $loan->institution_id)['needs_check']) {
            foreach ([$client, ...$loan->coBorrowers] as $person) {
                $problems[] = app(ClientChecks::class)->missing($person);
            }
            $problems = array_values(array_filter($problems));
        }
        if ($papers = app(LoanPapers::class)->missing($loan, LoanPapers::APPROVE)) {
            $problems[] = 'Papers still missing: '.implode('; ', $papers).'.';
        }
        $owed = $this->owedBy($client, $loan);
        $limit = $this->limitOf($client);
        if ($limit !== null && $owed + $amount > $limit) {
            $problems[] = 'The borrower may owe '.$money($limit).' at most. '.($owed > 0 ? $money($owed).' is owed or approved on other loans, so ' : '').$money(max(0, $limit - $owed)).' is left.';
        }

        $groups = $client->vicobaDebts();
        if ($groups['late'] > 0) {
            $problems[] = 'The borrower is late with '.$money($groups['late']).' of a loan from '.implode(' and ', $groups['groups']).'.';
        }

        foreach ($loan->coBorrowers as $person) {
            $theirs = $this->limitOf($person);
            if ($theirs !== null && ($debt = $this->owedBy($person, $loan)) + $amount > $theirs) {
                $problems[] = "{$person->full_name}, who borrows together, may owe ".$money($theirs).' at most and '.$money($debt).' is already owed.';
            }
            if (Loan::withoutGlobalScopes()->where('client_id', $person->id)->whereIn('status', ['Disbursed', 'Active', 'Written_Off'])->get()->contains(fn (Loan $one) => $one->status === 'Written_Off' || $one->daysOverdue() > 30)) {
                $problems[] = "{$person->full_name}, who borrows together, has a loan that is more than 30 days late or written off.";
            }
        }

        $others = Loan::withoutGlobalScopes()->with(['product' => fn ($query) => $query->withoutGlobalScopes()])->where('client_id', $client->id)->whereIn('status', ['Approved', 'Disbursed', 'Active'])
            ->whereNotIn('id', array_filter([$loan->id, $loan->refinances_loan_id]))->get();
        if ($alone = $product->is_only_loan ? $others->first() : $others->first(fn (Loan $other) => $other->product?->is_only_loan)) {
            $problems[] = ($product->is_only_loan ? $product->name.' is not given beside another loan' : $alone->product->name.' does not allow another loan beside it').": {$alone->loan_no} is open.";
        }

        $paid = Loan::withoutGlobalScopes()->where('client_id', $client->id)->where('status', 'Paid');
        if ($product->cooling_days > 0 && $last = (clone $paid)->where('product_id', $product->id)->where('id', '!=', $loan->refinances_loan_id ?? 0)->max('closed_date')) {
            $free = Carbon::parse($last)->addDays($product->cooling_days);
            if ($free->gt(today())) {
                $problems[] = "The last loan of this kind was cleared on {$free->copy()->subDays($product->cooling_days)->format('d M Y')}. The next one can start on {$free->format('d M Y')}.";
            }
        }

        $steps = $product->cycle_limits ?? [];
        $number = $paid->count() + 1;
        if (isset($steps[$number - 1]) && $amount > $steps[$number - 1]) {
            $problems[] = 'This is loan number '.$number.' of the borrower. It may be '.$money((float) $steps[$number - 1]).' at most.';
        }

        if ($step = app(LoanLadder::class)->caution($loan, $amount)) {
            $problems[] = $step;
        }

        if ((float) $loan->min_cover > 0 && ($gap = $this->cover->gap($loan, $amount)) > 0) {
            $problems[] = 'The collateral counts for '.$money($this->cover->cover($loan)).', and '.$money($this->cover->required($loan, $amount)).' is needed. '.$money($gap).' is missing.';
        }

        return [...$problems, ...$this->guarantees->problems($loan, $amount)];
    }

    /**
     * What no reason can get around: the institution's own rules refuse the loan.
     *
     * @return list<string>
     */
    public function refusals(Loan $loan, float $amount): array
    {
        return $loan->client ? app(DecisionRules::class)->about($loan, $amount)['refuse'] : [];
    }

    /** @param  array<string, mixed>  $settings */
    public function save(Institution $institution, array $settings): void
    {
        InstitutionSetting::setValue($institution->id, self::SETTING, json_encode([...self::settings($institution->id), ...$settings]));
    }
}
