<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\FixedDeposit;
use App\Models\RecurringDeposit;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\ShareAccount;
use App\Models\StandingOrder;
use Illuminate\Support\Facades\DB;

/** What a client who died leaves with us: nothing moves by itself any more, deposits are gathered, and the heirs are paid by their shares. */
class Estates
{
    public function __construct(private readonly SavingsService $savings, private readonly TermDeposits $deposits) {}

    /** @param  array{died_on: string, death_certificate_no: string}  $data */
    public function record(Client $client, array $data): void
    {
        DB::transaction(function () use ($client, $data): void {
            $client->update($data + ['is_active' => false]);
            $accounts = SavingsAccount::where('client_id', $client->id)->pluck('id');
            StandingOrder::whereIn('savings_account_id', $accounts)->running()->update(['stopped_at' => now()]);
            RecurringDeposit::where('client_id', $client->id)->where('status', 'Active')->update(['auto_pay' => false]);
            AuditLog::record('DEATH', $client, $client->client_no, 'Died on '.$client->died_on->format('d M Y').', certificate '.$client->death_certificate_no);
        });
    }

    /** Written on the wrong client. Only while no heir was paid. */
    public function undo(Client $client): void
    {
        if (! $client->died_on) {
            throw new \DomainException('This client is not marked as dead.');
        }
        if ($client->estate_letter_no) {
            throw new \DomainException('The heirs have already been paid.');
        }
        $client->update(['died_on' => null, 'death_certificate_no' => null, 'is_active' => true]);
        AuditLog::record('UPDATE', $client, $client->client_no, 'The death was written by mistake and taken back');
    }

    /** @return array<string, mixed> */
    public function of(Client $client): array
    {
        $accounts = SavingsAccount::with(['product', 'people'])->where('client_id', $client->id)->where('status', 'Active')->orderBy('id')->get();
        $loans = $client->loans()->whereIn('status', ['Disbursed', 'Active'])->get();

        return [
            'accounts' => $accounts->map(function (SavingsAccount $account): array {
                $owed = $this->savings->owedToday($account);

                return ['account' => $account, 'behind' => $account->guaranteed(), 'pays' => round((float) $account->balance + $owed['interest'] - $owed['tax'] - $owed['overdraft'], 2)] + $owed;
            }),
            'fixed' => FixedDeposit::where('client_id', $client->id)->whereIn('status', ['Active', 'Matured'])->get(),
            'recurring' => RecurringDeposit::with('installments')->where('client_id', $client->id)->whereIn('status', ['Active', 'Matured'])->get(),
            'shares' => ShareAccount::where('client_id', $client->id)->where('shares', '>', 0)->get(),
            'loans' => $loans, 'owes' => (float) $loans->sum(fn ($loan) => $loan->outstandingBalance),
            'heirs' => $client->heirs()->get(),
        ];
    }

    /** Ends every deposit for a set time and puts it into the savings of the client, from where the heirs are paid. */
    public function gather(Client $client, int $userId): float
    {
        $this->ensureDied($client);

        return DB::transaction(function () use ($client, $userId): float {
            $sum = 0.0;
            $open = fn (string $model) => $model::where('client_id', $client->id)->whereIn('status', ['Active', 'Matured'])->get();
            foreach ([...$open(FixedDeposit::class), ...$open(RecurringDeposit::class)] as $deposit) {
                $deposit->update(['savings_account_id' => $this->accountFor($client, $deposit->savings_account_id, $userId)->id]);
                $sum += $deposit instanceof FixedDeposit ? $this->deposits->closeFixed($deposit, JournalPoster::FROM_SAVINGS, null, $userId) : $this->deposits->closeRecurring($deposit, JournalPoster::FROM_SAVINGS, $userId);
            }
            if ($sum <= 0) {
                throw new \DomainException('There are no deposits to gather.');
            }

            return $sum;
        });
    }

    /** @param  array<int, array{method: string, reference?: ?string}>  $ways  Heir id => how they are paid. */
    public function pay(Client $client, SavingsAccount $account, string $letterNo, array $ways, int $userId): float
    {
        $this->ensureDied($client);
        if ($account->client_id !== $client->id) {
            throw new \DomainException('This account belongs to somebody else.');
        }
        $heirs = $client->heirs()->get();
        if (round((float) $heirs->sum('heir_share'), 2) !== 100.0) {
            throw new \DomainException('The shares of the heirs come to '.(float) $heirs->sum('heir_share').'%. They must come to 100%.');
        }
        if ($client->loans()->whereIn('status', ['Disbursed', 'Active'])->get()->sum(fn ($loan) => $loan->outstandingBalance) > 0) {
            throw new \DomainException('The client still owes a loan. Pay it from the savings or with the insurance first.');
        }
        if (in_array($account->kind, [SavingsAccount::JOINT, SavingsAccount::GROUP], true)) {
            throw new \DomainException('Others own this account too. Change its owners first.');
        }

        return DB::transaction(function () use ($client, $account, $letterNo, $heirs, $ways, $userId): float {
            $client->update(['estate_letter_no' => $letterNo]);

            return $this->savings->payHeirs($account, $heirs, $ways, $userId);
        });
    }

    private function ensureDied(Client $client): void
    {
        if (! $client->died_on) {
            throw new \DomainException('This client is not marked as dead.');
        }
    }

    private function accountFor(Client $client, ?int $wanted, int $userId): SavingsAccount
    {
        $account = SavingsAccount::where('client_id', $client->id)->where('status', 'Active')->orderByRaw('id = ? DESC', [(int) $wanted])->orderBy('id')->first();
        if ($account) {
            return $account;
        }
        $product = SavingsProduct::where('type', 'savings')->where('is_compulsory', false)->orderByDesc('is_active')->orderBy('id')->first() ?? throw new \DomainException('Make a savings product first. The money is gathered there.');

        return app(SavingsAccounts::class)->write(['client_id' => $client->id, 'product_id' => $product->id, 'branch_id' => $client->branch_id, 'institution_id' => $client->institution_id], $product, $userId);
    }
}
