<?php

namespace App\Services;

use App\Models\Client;
use App\Models\FixedDeposit;
use App\Models\InstitutionSetting;
use App\Models\OutgoingMessage;
use App\Models\RecurringDeposit;
use App\Models\RecurringDepositInstallment;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use Carbon\Carbon;

/** What a saver must be told, by law or by good manners. These are not campaigns: a client cannot be left out. */
class SavingsNotices
{
    /** An institution that writes to its savers itself sets this to 'off'. */
    public const SETTING = 'savings_notices';

    /** Days before a deposit ends. */
    public const BEFORE_END = 7;

    public function tell(?Client $client, string $subject, string $text): bool
    {
        if (! $client || $client->died_on || (blank($client->phone) && blank($client->email)) || InstitutionSetting::getValue((int) $client->institution_id, self::SETTING) === 'off') {
            return false;
        }
        OutgoingMessage::create(['institution_id' => $client->institution_id, 'client_id' => $client->id, 'channel' => filled($client->phone) ? 'sms' : 'email', 'subject' => $subject, 'status' => 'Waiting', 'text' => mb_substr($text, 0, 1500)]);

        return true;
    }

    /** Which movements savers are told of: 'off', 'out' for money that leaves, or 'all'. Each message costs, so the institution chooses. */
    public const ALERTS = 'savings_alerts';

    public function moved(SavingsTransaction $transaction): void
    {
        $account = $transaction->account;
        $wanted = InstitutionSetting::getValue((int) $account->institution_id, self::ALERTS) ?? 'off';
        if ($wanted === 'off' || ($wanted === 'out' && $transaction->isCredit())) {
            return;
        }
        $this->tell($account->client, 'Your savings account', 'TZS '.number_format((float) $transaction->amount).($transaction->isCredit() ? ' came into ' : ' left ')."your savings account {$account->account_no} on ".now()->format('d M Y H:i').'. Balance TZS '.number_format((float) $transaction->balance_after).". Ref {$transaction->reference}. Was it not you? Tell us at once.");
    }

    public function goalReached(SavingsAccount $account): void
    {
        $this->tell($account->client, 'Your savings goal', "Dear {$account->client?->first_name}, well done. Your savings account {$account->account_no} has reached the TZS ".number_format($account->goal_amount)." you were saving for {$account->goal_name}.");
    }

    /** The owner of a dormant account always hears that somebody uses it. */
    public function awake(SavingsAccount $account): void
    {
        $this->tell($account->client, 'Your savings account', "Dear {$account->client?->first_name}, your savings account {$account->account_no}, which nobody used for a long time, was used today. Was it not you? Tell us at once.");
    }

    /** Accounts whose owner did nothing for five months. The owner hears of it once. */
    public function nowInactive(SavingsAccount $account, Carbon $date): void
    {
        $account->update(['inactive_since' => $date->toDateString()]);
        $this->tell($account->client, 'Your savings account', "Dear {$account->client?->first_name}, your savings account {$account->account_no} has not been used for ".SavingsAccount::INACTIVE_MONTHS.' months and is now inactive. Your money is safe. Pay in or take out any amount to use it again.');
    }

    public function nowDormant(SavingsAccount $account): void
    {
        $this->tell($account->client, 'Your savings account', "Dear {$account->client?->first_name}, your savings account {$account->account_no} has not been used for a long time and is now dormant. Your money is safe and no fee is taken. Bring your identity card to use it again.");
    }

    public function endsSoon(FixedDeposit|RecurringDeposit $deposit): void
    {
        $deposit->update(['told_on' => today()->toDateString()]);
        $then = match ($deposit->at_maturity) {
            'renew' => 'It starts again with the interest added', 'renew_principal' => 'It starts again and the interest goes to your savings', 'savings' => 'Everything goes to your savings account', default => 'Come to be paid',
        };
        $this->tell($deposit->client, 'Your deposit', "Dear {$deposit->client?->first_name}, your deposit {$deposit->deposit_no} ends on {$deposit->maturity_date->format('d M Y')}. {$then}. Tell us before that day if you want something else.");
    }

    public function missed(RecurringDepositInstallment $installment): void
    {
        $deposit = $installment->recurringDeposit()->withoutGlobalScopes()->firstOrFail();
        $installment->update(['status' => 'Late', 'told_on' => today()->toDateString()]);
        $fee = (float) $deposit->missed_fee;
        $this->tell($deposit->client()->withoutGlobalScopes()->first(), 'Your deposit', 'The contribution of TZS '.number_format((float) $installment->amount)." for your deposit {$deposit->deposit_no} was due on {$installment->due_date->format('d M Y')} and has not been paid.".($fee > 0 ? ' A late contribution costs TZS '.number_format($fee).'.' : ''));
    }
}
