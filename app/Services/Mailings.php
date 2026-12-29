<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Mailing;
use App\Support\Csv;
use App\Support\MessageText;
use App\Support\Repeats;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Reports to the staff and statements to the clients, sent by email on their days. */
class Mailings
{
    public function __construct(private Messenger $messenger, private OwnReports $reports, private ClientStatement $statements) {}

    public function sendDue(): int
    {
        $sent = 0;
        foreach (Mailing::withoutGlobalScopes()->where('is_active', true)->whereDate('next_on', '<=', today()->toDateString())->get() as $mailing) {
            Tenant::set($mailing->institution_id);
            try {
                $sent += $this->send($mailing);
            } finally {
                // The day moves on even after a problem, which stays visible, so one bad report does not come every day.
                $mailing->update(['next_on' => Repeats::next($mailing->next_on, $mailing->repeats, today()->endOfDay())?->toDateString() ?? $mailing->next_on]);
                Tenant::clear();
            }
        }

        return $sent;
    }

    /** @return int How many emails left. */
    public function send(Mailing $mailing): int
    {
        $problem = null;
        $count = 0;
        try {
            $count = $mailing->kind === 'statements' ? $this->toClients($mailing) : $this->toStaff($mailing);
            $problem = $count === 0 ? 'Nothing was sent. Look at the message log.' : null;
        } catch (\Throwable $e) {
            report($e);
            $problem = $e instanceof \DomainException ? $e->getMessage() : 'It could not be sent.';
        }
        $mailing->update(['last_sent_at' => now(), 'last_count' => $count, 'last_problem' => $problem]);

        return $count;
    }

    private function toStaff(Mailing $mailing): int
    {
        $report = $mailing->report ?? throw new \DomainException('The report is gone.');
        $file = Str::slug($report->name).'-'.today()->toDateString().'.csv';
        $contents = Csv::text($this->reports->lines($report));

        return collect($mailing->emails)->filter(fn (string $email) => $this->messenger->email($email, $mailing->subject, $mailing->message, $mailing->institution_id, $mailing, [$file => $contents]))->count();
    }

    private function toClients(Mailing $mailing): int
    {
        $to = CarbonImmutable::yesterday();
        $from = match ($mailing->repeats) {
            'daily' => $to, 'weekly' => $to->subDays(6), 'fortnightly' => $to->subDays(13), 'quarterly' => $to->addDay()->subMonthsNoOverflow(3), default => $to->addDay()->subMonthNoOverflow(),
        };
        $clients = Client::where('is_active', true)->whereNotNull('email')->where('email', '!=', '')
            ->when($mailing->loan_product_id,
                fn ($query) => $query->whereHas('loans', fn ($loan) => $loan->whereIn('status', ['Disbursed', 'Active'])->where('product_id', $mailing->loan_product_id)),
                fn ($query) => $query->where(fn ($any) => $any->whereHas('loans', fn ($loan) => $loan->whereIn('status', ['Disbursed', 'Active']))->orWhereHas('savingsAccounts', fn ($account) => $account->where('status', 'Active'))));
        $sent = 0;
        foreach ($clients->lazyById(100) as $client) {
            $sent += rescue(fn () => $this->statement($client, $from, $to, $mailing->subject, $mailing->message, $mailing), false) ? 1 : 0;
        }

        return $sent;
    }

    public function statement(Client $client, CarbonImmutable $from, CarbonImmutable $to, string $subject, string $message, ?Mailing $mailing = null): bool
    {
        return $this->messenger->email($client->email, $subject, MessageText::fill($message, $client), $client->institution_id, $mailing ?? $client, ['statement-'.$client->client_no.'-'.$to->toDateString().'.pdf' => $this->statements->pdf($client, $from, $to)]);
    }
}
