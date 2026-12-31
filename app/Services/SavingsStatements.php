<?php

namespace App\Services;

use App\Models\Client;
use App\Models\InstitutionSetting;
use App\Models\OutgoingMessage;
use App\Models\SavingsAccount;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Statements of savings accounts: shown, printed, and sent by email after every month. */
class SavingsStatements
{
    /** An institution that wants them sent sets this to 'on'. */
    public const SETTING = 'savings_statements';

    /** A night that was missed is made up in the first days of the month. */
    private const DAYS = 5;

    /** @return array<string, mixed> */
    public function data(SavingsAccount $account, ReportPeriod $period): array
    {
        $before = $account->transactions()->where('created_at', '<', $period->start)->latest('id')->first();
        $next = $account->transactions()->where('created_at', '>=', $period->start)->oldest('id')->first();

        return [
            'account' => $account->load('client', 'product', 'people', 'institution'),
            'period' => $period,
            'opening' => (float) ($before?->balance_after ?? $next?->balance_before ?? $account->balance),
            'transactions' => $account->transactions()->whereDate('created_at', '>=', $period->start)->whereDate('created_at', '<=', $period->end)->orderBy('id')->get(),
        ];
    }

    /** @return Builder<SavingsAccount>|array{} Accounts whose statement of last month has not been written down to be sent. */
    public function due(CarbonImmutable $date): Builder|array
    {
        if ($date->day > self::DAYS) {
            return [];
        }
        $month = $date->subMonthNoOverflow()->startOfMonth();

        return SavingsAccount::withoutGlobalScopes()
            ->whereIn('institution_id', InstitutionSetting::where('setting_key', self::SETTING)->where('setting_value', 'on')->select('institution_id'))
            ->where('status', 'Active')->whereDate('opened_at', '<=', $month->endOfMonth())
            ->whereIn('client_id', Client::withoutGlobalScopes()->whereNotNull('email')->where('email', '!=', '')->whereNull('died_on')->select('id'))
            // An empty account that nobody touched has nothing to tell.
            ->where(fn (Builder $query) => $query->where('balance', '!=', 0)->orWhereHas('transactions', fn (Builder $moves) => $moves->withoutGlobalScopes()->where('created_at', '>=', $month)))
            ->whereNotIn('id', OutgoingMessage::withoutGlobalScopes()->whereNotNull('savings_account_id')->whereDate('statement_month', $month)->select('savings_account_id'));
    }

    public function queue(SavingsAccount $account, CarbonImmutable $date): void
    {
        $month = $date->subMonthNoOverflow()->startOfMonth();
        $client = Client::withoutGlobalScopes()->findOrFail($account->client_id);
        OutgoingMessage::create([
            'institution_id' => $account->institution_id, 'client_id' => $client->id, 'channel' => 'email', 'status' => 'Waiting',
            'savings_account_id' => $account->id, 'statement_month' => $month->toDateString(),
            'subject' => 'Statement of '.$account->account_no.', '.$month->format('F Y'),
            'text' => "Dear {$client->first_name},\n\nThe statement of your savings account {$account->account_no} for {$month->format('F Y')} is attached. Tell us within 30 days if something in it is not right.",
        ]);
    }

    /** @return array<string, string> File name => the paper, for an email that carries a statement. */
    public function attachment(OutgoingMessage $message): array
    {
        $account = SavingsAccount::withoutGlobalScopes()->find($message->savings_account_id);
        if (! $account || ! $message->statement_month) {
            return [];
        }
        $month = CarbonImmutable::parse($message->statement_month);

        return Tenant::runAs((int) $account->institution_id, fn (): array => [
            "statement-{$account->account_no}-{$month->format('Y-m')}.pdf" => PdfPaper::render('savings.papers.statement', $this->data($account, new ReportPeriod($month, $month->endOfMonth()))),
        ]);
    }
}
