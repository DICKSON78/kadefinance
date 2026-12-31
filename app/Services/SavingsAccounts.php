<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Group;
use App\Models\SavingsAccount;
use App\Models\SavingsPerson;
use App\Models\SavingsProduct;
use Illuminate\Support\Facades\DB;

/** Opening savings accounts, and who owns them and signs for them. */
class SavingsAccounts
{
    public const ADULT = 18;

    public function __construct(private readonly DepositLaw $law, private readonly SavingsCharges $charges) {}

    /**
     * @param  array{client_id: int, product_id: int, branch_id?: ?int, institution_id: int, kind?: string, title?: ?string, group_id?: ?int, signs_needed?: int}  $data
     * @param  list<array<string, mixed>>  $people
     */
    public function open(array $data, array $people, int $userId): SavingsAccount
    {
        $client = Client::findOrFail($data['client_id']);
        $product = SavingsProduct::findOrFail($data['product_id']);
        if (! $client->is_active || $client->died_on) {
            throw new \DomainException($client->full_name.' is switched off, so no account can be opened.');
        }
        if (! $product->is_active || $product->type !== 'savings') {
            throw new \DomainException($product->name.' is not a savings product in use.');
        }
        $this->law->ensureMayTake($product, (int) $data['institution_id']);

        return DB::transaction(function () use ($data, $people, $client, $product, $userId): SavingsAccount {
            $account = $this->write($data, $product, $userId);
            $this->setPeople($account, $data, $people, $client);
            $this->charges->opened($account, $userId);
            AuditLog::record('CREATE', $account, $account->account_no, 'Opened savings account, '.strtolower(SavingsAccount::KINDS[$account->kind]));

            return $account;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function write(array $data, SavingsProduct $product, int $userId): SavingsAccount
    {
        return SavingsAccount::create([
            'account_no' => 'ACC-'.str_pad((string) ((SavingsAccount::withoutGlobalScopes()->max('id') ?? 0) + 1), 6, '0', STR_PAD_LEFT),
            'balance' => 0, 'interest_rate' => $product->interest_rate, 'status' => 'Active', 'opened_at' => now(), 'created_by' => $userId, ...$data,
        ]);
    }

    /**
     * Changes who owns the account and who signs. What was signed before stays on the movements.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $people
     */
    public function change(SavingsAccount $account, array $data, array $people): void
    {
        DB::transaction(function () use ($account, $data, $people): void {
            $this->setPeople($account, $data, $people, $account->client);
            AuditLog::record('UPDATE', $account, $account->account_no, SavingsAccount::KINDS[$account->kind].', '.$account->signs_needed.' to sign: '.implode(', ', $account->load('people')->signers()));
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $people
     */
    private function setPeople(SavingsAccount $account, array $data, array $people, Client $client): void
    {
        $kind = $data['kind'] ?? SavingsAccount::SINGLE;
        if ($kind !== SavingsAccount::MINOR && blank($client->id_number)) {
            throw new \DomainException('Write the identity number of '.$client->full_name.' on the client first. No account is opened for somebody we do not know.');
        }
        $people = $kind === SavingsAccount::SINGLE ? [] : array_values(array_filter($people, fn (array $person) => filled($person['full_name'] ?? null) || filled($person['client_no'] ?? null)));
        $isChild = $client->date_of_birth && $client->date_of_birth->copy()->addYears(self::ADULT)->isFuture();
        $problem = match (true) {
            $kind === SavingsAccount::MINOR && ! $isChild => 'An account of a child needs an owner younger than '.self::ADULT.', with the date of birth written on the client.',
            $kind !== SavingsAccount::MINOR && $isChild => $client->full_name.' is younger than '.self::ADULT.'. Open an account of a child, with a guardian.',
            $kind !== SavingsAccount::SINGLE && $people === [] => ['joint' => 'Write the other owner.', 'minor' => 'Write the guardian of the child.', 'group' => 'Write who else signs for the group.'][$kind],
            $kind === SavingsAccount::GROUP && blank($data['title'] ?? null) && blank($data['group_id'] ?? null) => 'Write the name of the group.',
            default => null,
        };
        if ($problem) {
            throw new \DomainException($problem);
        }
        $role = ['joint' => 'owner', 'minor' => 'guardian', 'group' => 'signatory'][$kind] ?? null;
        $rows = array_map(function (array $person) use ($role, $client): array {
            $same = filled($person['client_no'] ?? null) ? Client::where('client_no', trim((string) $person['client_no']))->first() : null;
            if (filled($person['client_no'] ?? null) && (! $same || $same->id === $client->id)) {
                throw new \DomainException('No other client has the number '.$person['client_no'].'.');
            }

            return [
                'role' => $role, 'client_id' => $same?->id, 'full_name' => $person['full_name'] ?? null ?: $same->full_name, 'phone' => $person['phone'] ?? null ?: $same?->phone,
                'id_number' => $person['id_number'] ?? null ?: $same?->id_number, 'relationship' => $person['relationship'] ?? null, 'may_sign' => (bool) ($person['may_sign'] ?? true),
            ];
        }, $people);
        foreach ($rows as $row) {
            if ($row['may_sign'] && blank($row['id_number'])) {
                throw new \DomainException('Write the identity number of '.$row['full_name'].', who signs for the account.');
            }
        }
        $signers = count(array_filter($rows, fn (array $row) => $row['may_sign'])) + ($kind === SavingsAccount::MINOR ? 0 : 1);
        $needed = $kind === SavingsAccount::SINGLE ? 1 : max(1, (int) ($data['signs_needed'] ?? 1));
        if ($needed > $signers) {
            throw new \DomainException("{$needed} must sign, but only {$signers} may.");
        }
        $group = $kind === SavingsAccount::GROUP ? Group::find($data['group_id'] ?? null) : null;
        $account->update(['kind' => $kind, 'signs_needed' => $needed, 'group_id' => $group?->id, 'title' => $kind === SavingsAccount::GROUP ? ($data['title'] ?? null ?: $group?->name) : null]);
        $account->people()->delete();
        foreach ($rows as $row) {
            SavingsPerson::create($row + ['institution_id' => $account->institution_id, 'savings_account_id' => $account->id]);
        }
    }
}
