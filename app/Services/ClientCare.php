<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\ReferralReward;
use App\Models\RepaymentSchedule;
use App\Support\LoanPeriods;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Keeping good clients: what to offer them next, whom they brought, and why others left. */
class ClientCare
{
    private const SETTING = 'client_care';

    public const WHEN = ['lent' => 'The new client got a loan', 'paid' => 'The new client paid a first installment', 'finished' => 'The new client paid off a loan'];

    /** A loan this far repaid is near enough its end to speak of the next one. */
    private const NEARLY = 0.75;

    /** This part of the installments on time, and the next loan may be larger. */
    private const ON_TIME = 0.95;

    /** After this many days without a new loan a borrower counts as gone. */
    public const GONE_AFTER = 60;

    /** @return array{growth: int, reward: float, when: string} */
    public static function rules(int $institutionId): array
    {
        return [...['growth' => 25, 'reward' => 0.0, 'when' => 'paid'], ...(json_decode((string) InstitutionSetting::getValue($institutionId, self::SETTING), true) ?: [])];
    }

    /** @param  array{growth: int, reward: float, when: string}  $rules */
    public function saveRules(int $institutionId, array $rules): void
    {
        InstitutionSetting::setValue($institutionId, self::SETTING, json_encode($rules));
        AuditLog::record('UPDATE', Tenant::institution(), 'CRM', 'Changed the rules for next loans and rewards');
    }

    /**
     * Borrowers who paid well and are at the end of a loan or just past it, with an amount they can carry.
     *
     * @return Collection<int, array{loan: Loan, client: Client, onTime: int, due: int, part: int, offer: float, why: string}>
     */
    public function nextLoans(?int $officerId = null): Collection
    {
        $growth = self::rules(Tenant::require())['growth'];
        $loans = Loan::with(['client', 'product', 'schedules'])->when($officerId, fn (Builder $query) => $query->where('loan_officer_id', $officerId))
            ->where(fn (Builder $any) => $any->whereIn('status', ['Disbursed', 'Active'])->orWhere(fn (Builder $paid) => $paid->where('status', 'Paid')->whereDate('closed_date', '>=', today()->subYear()->toDateString())))
            ->whereHas('client', fn (Builder $client) => $client->where('is_active', true)->whereNull('died_on')->whereDoesntHave('loans', fn (Builder $other) => $other->whereIn('status', ['Pending', 'Approved_Level1', 'Approved', 'Written_Off'])))
            ->orderByDesc('id')->get()->groupBy('client_id')
            // Somebody with two loans running has enough.
            ->filter(fn (Collection $own): bool => $own->whereIn('status', ['Disbursed', 'Active'])->count() < 2)
            ->map(fn (Collection $own): Loan => $own->first(fn (Loan $loan): bool => $loan->status !== 'Paid') ?? $own->first());

        return $loans->map(fn (Loan $loan): ?array => $this->offer($loan, $growth))->filter()->sortByDesc('offer')->values()->toBase();
    }

    /** At the end of the loan, or near it, with nothing left unpaid and installments paid on time: the borrower can carry more. */
    public function paidWell(Loan $loan): bool
    {
        $record = $this->record($loan);

        return $record !== null && $record['share'] >= self::ON_TIME;
    }

    /** @return ?array{due: int, onTime: int, share: float, part: float} Null when it is too early to say, or the borrower pays badly. */
    private function record(Loan $loan): ?array
    {
        $rows = $loan->schedules;
        $due = $rows->filter(fn (RepaymentSchedule $row): bool => $row->isFullyPaid() || $row->due_date?->lt(today()));
        $total = (float) $rows->sum(fn (RepaymentSchedule $row): float => $row->principal + $row->interest + $row->fees);
        $part = $total > 0 ? 1 - (float) $rows->sum(fn (RepaymentSchedule $row): float => $row->unpaid()) / $total : 0;
        if ($due->isEmpty() || ($loan->status !== 'Paid' && $part < self::NEARLY) || $due->contains(fn (RepaymentSchedule $row): bool => ! $row->isFullyPaid())) {
            return null;
        }
        $late = $due->filter(fn (RepaymentSchedule $row): bool => $row->paid_at !== null && $row->paid_at->copy()->startOfDay()->gt($row->due_date->copy()->addDays(3)));
        $share = ($due->count() - $late->count()) / $due->count();
        if ($share < 0.7 || $late->contains(fn (RepaymentSchedule $row): bool => $row->due_date->diffInDays($row->paid_at) > 30)) {
            return null;
        }

        return ['due' => $due->count(), 'onTime' => $due->count() - $late->count(), 'share' => $share, 'part' => $part];
    }

    /** @return ?array{loan: Loan, client: Client, onTime: int, due: int, part: int, offer: float, why: string} */
    private function offer(Loan $loan, int $growth): ?array
    {
        $record = $this->record($loan);
        $rows = $loan->schedules;
        $lent = (float) $loan->disbursed_amount;
        if ($record === null || $lent <= 0) {
            return null;
        }
        [$offer, $why] = $record['share'] >= self::ON_TIME ? [$lent * (1 + $growth / 100), 'Paid on time'] : [$lent, 'Was late a few times'];
        $client = $loan->client;
        $installment = (float) $rows->max('total') * LoanPeriods::perMonth($loan->tenor_unit);
        if ((float) $client->monthly_income > 0 && $installment > 0) {
            $left = (float) $client->monthly_income - (float) $client->monthly_expenses;
            $most = $lent * max(0, $left) * ((float) $loan->product?->max_installment_share ?: 50) / 100 / $installment;
            if ($most < $offer) {
                [$offer, $why] = [$most, 'As much as their income carries'];
            }
        }
        if ($loan->product?->max_amount > 0 && $offer > (float) $loan->product->max_amount) {
            [$offer, $why] = [(float) $loan->product->max_amount, 'The most this product lends'];
        }
        $offer = floor($offer / 10000) * 10000;

        return $offer > 0 && $offer >= (float) $loan->product?->min_amount ? ['loan' => $loan, 'client' => $client, 'onTime' => $record['onTime'], 'due' => $record['due'], 'part' => (int) round($record['part'] * 100), 'offer' => $offer, 'why' => $why] : null;
    }

    /** Clients brought by others, whose reward was not paid. @return Builder<Client> */
    public function brought(): Builder
    {
        return Client::with(['broughtBy', 'loans'])->whereNotNull('brought_by');
    }

    /** @return Collection<int, Client> */
    public function rewardsDue(): Collection
    {
        $rules = self::rules(Tenant::require());
        if ($rules['reward'] <= 0) {
            return collect();
        }

        return $this->brought()->whereNotIn('id', ReferralReward::whereNull('reversed_at')->select('brought_id'))->whereHas('broughtBy', fn (Builder $client) => $client->where('is_active', true)->whereNull('died_on'))
            ->whereHas('loans', fn (Builder $loan) => match ($rules['when']) {
                'finished' => $loan->where('status', 'Paid'), 'lent' => $loan->whereIn('status', ['Disbursed', 'Active', 'Paid']), default => $loan->whereHas('repayments')
            })->latest('id')->get()->toBase();
    }

    /** @param  array{paid_on: string, payment_method: string, reference?: ?string}  $data */
    public function reward(Client $brought, array $data, int $userId): ReferralReward
    {
        return DB::transaction(function () use ($brought, $data, $userId): ReferralReward {
            Client::whereKey($brought->id)->lockForUpdate()->first();
            if (! $this->rewardsDue()->contains('id', $brought->id)) {
                throw new \DomainException('There is no reward to pay for '.$brought->full_name.'.');
            }
            $reward = ReferralReward::create(['institution_id' => $brought->institution_id, 'client_id' => $brought->brought_by, 'brought_id' => $brought->id, 'amount' => self::rules((int) $brought->institution_id)['reward'],
                'paid_on' => $data['paid_on'], 'payment_method' => $data['payment_method'], 'reference' => $data['reference'] ?? null, 'created_by' => $userId]);
            $journals = app(JournalPoster::class);
            $journals->post($journals->referralReward($reward));
            AuditLog::record('PAY', $reward->client, $reward->client->client_no, 'Reward of TZS '.number_format((float) $reward->amount).' for bringing '.$brought->full_name);

            return $reward;
        });
    }

    public function takeBack(ReferralReward $reward, string $reason, int $userId): void
    {
        DB::transaction(function () use ($reward, $reason, $userId): void {
            $reward = ReferralReward::whereKey($reward->id)->lockForUpdate()->firstOrFail();
            if ($reward->reversed_at) {
                throw new \DomainException('This has already been reversed.');
            }
            $reward->update(['reversed_at' => now(), 'reversal_reason' => $reason]);
            $journals = app(JournalPoster::class);
            if ($journal = $journals->existing('referral_reward', $reward->id)) {
                $journals->post($journals->reversal($journal, 'referral_reward_reversal', $reward->id, $reason, $userId));
            }
            AuditLog::record('REVERSE', $reward->client, $reward->client->client_no, 'Reversed a reward: '.$reason);
        });
    }

    /** @param  array{left_on: string, left_reason: string, left_note?: ?string}  $data */
    public function leave(Client $client, array $data): void
    {
        if ($client->loans()->whereIn('status', ['Pending', 'Approved_Level1', 'Approved', 'Disbursed', 'Active'])->exists()) {
            throw new \DomainException($client->full_name.' still has a loan here. Close it first.');
        }
        if ((float) $client->savingsAccounts()->where('status', 'Active')->sum('balance') > 0 || $client->fixedDeposits()->where('status', 'Active')->exists()) {
            throw new \DomainException($client->full_name.' still has money here. Give it back first.');
        }
        $client->update([...$data, 'is_active' => false]);
        AuditLog::record('UPDATE', $client, $client->client_no, 'Left: '.Client::LEFT_FOR[$data['left_reason']]);
    }

    public function comeBack(Client $client): void
    {
        $client->update(['left_on' => null, 'left_reason' => null, 'left_note' => null, 'is_active' => true]);
        AuditLog::record('UPDATE', $client, $client->client_no, 'Came back');
    }

    /**
     * Of the borrowers who paid off a loan, how many took another within 60 days or had one running. By the month they
     * finished; the newest months are left out until their 60 days are over.
     *
     * @return Collection<string, array{finished: int, stayed: int}>
     */
    public function stayed(): Collection
    {
        $from = today()->subDays(self::GONE_AFTER)->startOfMonth()->subMonths(11);
        $closed = Loan::where('status', 'Paid')->whereDate('closed_date', '>=', $from->toDateString())->whereDate('closed_date', '<=', today()->subDays(self::GONE_AFTER)->toDateString())->get(['id', 'client_id', 'closed_date']);
        $others = Loan::whereIn('client_id', $closed->pluck('client_id')->unique())->whereNotNull('disbursement_date')->whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off'])->get(['id', 'client_id', 'disbursement_date', 'closed_date', 'status'])->groupBy('client_id');
        $stayed = fn (Loan $loan): bool => $others->get($loan->client_id, collect())->contains(fn (Loan $other): bool => ! $other->is($loan) && $other->disbursement_date->lte($loan->closed_date->copy()->addDays(self::GONE_AFTER)) && ($other->disbursement_date->gt($loan->closed_date) || ! $other->closed_date || $other->closed_date->gt($loan->closed_date)));

        return collect(range(0, 11))->mapWithKeys(function (int $step) use ($from, $closed, $stayed): array {
            $month = Carbon::parse($from)->addMonths($step);
            $own = $closed->filter(fn (Loan $loan): bool => $loan->closed_date->isSameMonth($month));

            return [$month->format('M') => ['finished' => $own->count(), 'stayed' => $own->filter($stayed)->count()]];
        });
    }
}
