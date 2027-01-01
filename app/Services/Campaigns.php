<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\Client;
use App\Models\Loan;
use App\Models\OutgoingMessage;
use App\Support\MessageText;
use App\Support\Repeats;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Messages to many clients. They are written down first and leave within a minute. */
class Campaigns
{
    private const RUNNING = ['Disbursed', 'Active'];

    /** Something happened to a client. Written with the work itself, so nobody hears of what did not happen. */
    public function happened(string $event, ?Client $client, ?Loan $loan = null, ?float $amount = null): void
    {
        if (! $client || $client->no_campaigns) {
            return;
        }
        $campaigns = Campaign::withoutGlobalScopes()->where('institution_id', $client->institution_id)->where('event', $event)->where('status', 'Active')->get();
        foreach ($campaigns as $campaign) {
            if (($campaign->kind !== Campaign::OFFER || $client->wants_offers) && $this->suits($campaign, $client, $loan)) {
                // A message that cannot be written never stops the payment it tells of.
                rescue(fn () => $this->write($campaign, $client, $loan, $amount === null ? [] : ['amount' => 'TZS '.number_format($amount)]));
            }
        }
    }

    /**
     * Everyone a campaign reaches, one at a time.
     *
     * @return iterable<array{0: Client, 1: Loan|null}>
     */
    public function reaches(Campaign $campaign): iterable
    {
        foreach ($this->clients($campaign)->with(['branch' => fn ($query) => $query->withoutGlobalScopes(), 'institution', 'savingsAccounts'])->lazyById(200) as $client) {
            yield [$client, $this->loanOf($campaign, $client)];
        }
    }

    public function count(Campaign $campaign): int
    {
        return $this->clients($campaign)->count();
    }

    /** Write the messages of a campaign whose time has come. */
    public function run(Campaign $campaign): int
    {
        return DB::transaction(function () use ($campaign): int {
            $campaign = Campaign::withoutGlobalScopes()->lockForUpdate()->findOrFail($campaign->id);
            if ($campaign->status !== 'Active' || $campaign->event || ! $campaign->next_at || $campaign->next_at->isFuture()) {
                return 0;
            }
            $written = 0;
            foreach ($this->reaches($campaign) as [$client, $loan]) {
                $written += $this->write($campaign, $client, $loan) ? 1 : 0;
            }
            $next = Repeats::next($campaign->next_at, $campaign->repeats);
            $campaign->update(['last_ran_at' => now(), 'next_at' => $next, 'status' => $next ? 'Active' : 'Done']);

            return $written;
        });
    }

    /** Everything that is due now: campaigns first, then the messages that wait. */
    public function send(): int
    {
        foreach (Campaign::withoutGlobalScopes()->where('status', 'Active')->whereNull('event')->where('next_at', '<=', now())->get() as $campaign) {
            Tenant::set($campaign->institution_id);
            try {
                rescue(fn () => $this->run($campaign));
            } finally {
                Tenant::clear();
            }
        }

        $sent = 0;
        foreach (OutgoingMessage::withoutGlobalScopes()->where('status', 'Waiting')->orderBy('id')->limit(300)->get() as $message) {
            // Taken before it is sent: a message that fails halfway is not sent a second time.
            if (! OutgoingMessage::withoutGlobalScopes()->whereKey($message->id)->where('status', 'Waiting')->update(['status' => 'Failed', 'sent_at' => now()])) {
                continue;
            }
            $client = Client::withoutGlobalScopes()->find($message->client_id);
            $files = $message->savings_account_id ? rescue(fn () => app(SavingsStatements::class)->attachment($message), []) : [];
            // A statement without its paper says nothing.
            if ($message->savings_account_id && $files === []) {
                continue;
            }
            if ($client && app(Messenger::class)->toClient($client, $message->channel, $message->subject ?: 'Message', $message->text, $message, $files) > 0) {
                $message->update(['status' => 'Sent', 'sent_at' => now()]);
                $sent++;
            }
        }

        return $sent;
    }

    /** @param  array<string, string>  $more */
    private function write(Campaign $campaign, Client $client, ?Loan $loan, array $more = []): ?OutgoingMessage
    {
        $reachable = ($campaign->channel !== 'email' && filled($client->phone)) || ($campaign->channel !== 'sms' && filled($client->email));
        if (! $reachable) {
            return null;
        }

        return OutgoingMessage::create([
            'institution_id' => $campaign->institution_id, 'campaign_id' => $campaign->id, 'client_id' => $client->id, 'loan_id' => $loan?->id,
            'channel' => $campaign->channel, 'subject' => $campaign->subject ?: $campaign->name, 'text' => mb_substr(MessageText::fill($campaign->message, $client, $loan, $more), 0, 1500),
        ]);
    }

    /** @return Builder<Client> */
    private function clients(Campaign $campaign): Builder
    {
        $filters = $campaign->filters ?? [];
        $days = (int) ($filters['days'] ?? 0);
        $loans = fn (Builder $query) => $query->when($filters['loan_product_id'] ?? null, fn (Builder $query, $product) => $query->where('product_id', $product))->when($filters['loan_officer_id'] ?? null, fn (Builder $query, $officer) => $query->where('loan_officer_id', $officer));
        $has = fn (Builder $query, callable $which) => $query->whereHas('loans', fn (Builder $loan) => $which($loans($loan)));

        $query = Client::withoutGlobalScopes()->whereNull('deleted_at')->where('institution_id', $campaign->institution_id)->where('is_active', true)->where('no_campaigns', false)
            ->when($campaign->kind === Campaign::OFFER, fn (Builder $query) => $query->where('wants_offers', true))
            ->when($filters['branch_id'] ?? null, fn (Builder $query, $branch) => $query->where('branch_id', $branch))
            ->when($filters['gender'] ?? null, fn (Builder $query, $gender) => $query->where('gender', $gender))
            ->when($filters['group_id'] ?? null, fn (Builder $query, $group) => $query->whereHas('groups', fn (Builder $groups) => $groups->where('groups.id', $group)));

        return match ($campaign->audience) {
            'borrowers' => $has($query, fn (Builder $loan) => $loan->whereIn('status', self::RUNNING)),
            'late' => $has($query, fn (Builder $loan) => $loan->whereIn('status', self::RUNNING)->whereHas('schedules', fn (Builder $row) => $row->where('balance', '>', 0)->whereDate('due_date', '<=', today()->subDays(max(1, $days))->toDateString()))),
            'due' => $has($query, fn (Builder $loan) => $loan->whereIn('status', self::RUNNING)->whereHas('schedules', fn (Builder $row) => $row->where('balance', '>', 0)->whereDate('due_date', '>=', today()->toDateString())->whereDate('due_date', '<=', today()->addDays($days ?: 3)->toDateString()))),
            'approved' => $has($query, fn (Builder $loan) => $loan->where('status', 'Approved')),
            'finished' => $has($query, fn (Builder $loan) => $loan->where('status', 'Paid')->when($days, fn (Builder $loan) => $loan->whereDate('closed_date', '>=', today()->subDays($days)->toDateString())))->whereDoesntHave('loans', fn (Builder $loan) => $loan->whereIn('status', ['Pending', 'Approved', ...self::RUNNING])),
            'never' => $query->whereDoesntHave('loans'),
            'savers' => $query->whereHas('savingsAccounts', fn (Builder $account) => $account->where('status', 'Active')),
            'sleeping' => $query->whereHas('savingsAccounts', fn (Builder $account) => $account->where('status', 'Active')->where('is_dormant', true)),
            'birthday' => $query->whereMonth('date_of_birth', today()->month)->whereDay('date_of_birth', today()->day),
            default => $query,
        };
    }

    /** The loan the message speaks of: the one that is most late, else the newest that fits. */
    private function loanOf(Campaign $campaign, Client $client): ?Loan
    {
        $status = match ($campaign->audience) {
            'approved' => ['Approved'], 'finished' => ['Paid'], default => self::RUNNING
        };

        return $client->loans()->withoutGlobalScopes()->whereIn('status', $status)
            ->when($campaign->filters['loan_product_id'] ?? null, fn (Builder $query, $product) => $query->where('product_id', $product))
            ->with(['schedules', 'loanOfficer'])->orderByDesc('days_overdue')->orderByDesc('id')->first();
    }

    private function suits(Campaign $campaign, Client $client, ?Loan $loan): bool
    {
        $filters = $campaign->filters ?? [];

        return (! ($filters['branch_id'] ?? null) || (int) $filters['branch_id'] === $client->branch_id)
            && (! ($filters['gender'] ?? null) || $filters['gender'] === $client->gender)
            && (! ($filters['loan_product_id'] ?? null) || (int) $filters['loan_product_id'] === $loan?->product_id);
    }
}
