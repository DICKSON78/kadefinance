<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Coa;
use App\Models\Group;
use App\Models\Guarantor;
use App\Models\JournalEntry;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\Csv;
use App\Support\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** The other lists an institution brings along: teams, guarantors, staff, accounts and journals. Nothing is saved unless every line is right. */
class OfficeData
{
    public const COLUMNS = [
        'groups' => ['code' => true, 'name' => true, 'branch_code' => false, 'description' => false],
        'group_members' => ['group_code' => true, 'client' => true, 'role' => false],
        'guarantors' => ['first_name' => true, 'last_name' => true, 'phone' => true, 'middle_name' => false, 'id_type' => false, 'id_number' => false, 'address' => false, 'relationship' => false, 'occupation' => false, 'employer' => false, 'monthly_income' => false],
        'staff' => ['first_name' => true, 'last_name' => true, 'phone' => true, 'joining_date' => true, 'basic_salary' => true, 'emp_no' => false, 'gender' => false, 'email' => false, 'designation' => false, 'department' => false, 'nssf_no' => false, 'tin' => false, 'bank_name' => false, 'bank_account_no' => false, 'branch_code' => false],
        'accounts' => ['code' => true, 'name' => true, 'type' => true, 'description' => false],
        'journals' => ['reference' => true, 'date' => true, 'account_code' => true, 'debit' => false, 'credit' => false, 'description' => true],
    ];

    public const EXAMPLES = [
        'groups' => ['UMOJA', 'Umoja Women', '', 'Meets on Mondays'],
        'group_members' => ['UMOJA', '0712000001', 'Chair'],
        'guarantors' => ['Peter', 'Juma', '0712000003', '', 'NIDA', '19850101000000000001', 'Mbezi', 'Brother', 'Teacher', '', '800000'],
        'staff' => ['Neema', 'Said', '0712000004', '2025-01-15', '700000', '', 'Female', '', 'Cashier', 'Finance', '', '', 'NMB', '', ''],
        'accounts' => ['5950', 'Security Services', 'Expense', ''],
        'journals' => ['OPEN-1', '2026-12-31', '1100', '5000000', '', 'Opening balance of the bank'],
    ];

    private const RULES = [
        'groups' => ['code' => ['required', 'string', 'max:50'], 'name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:500']],
        'group_members' => ['group_code' => ['required'], 'client' => ['required'], 'role' => ['nullable', 'string', 'max:50']],
        'guarantors' => ['first_name' => ['required', 'string', 'max:255'], 'last_name' => ['required', 'string', 'max:255'], 'phone' => ['required', 'string', 'max:20', 'regex:/(\d\D*){9}/']],
        'staff' => ['first_name' => ['required', 'string', 'max:255'], 'last_name' => ['required', 'string', 'max:255'], 'phone' => ['required', 'string', 'max:20'], 'joining_date' => ['required', 'date_format:Y-m-d'], 'basic_salary' => ['required', 'numeric', 'min:0'], 'emp_no' => ['nullable', 'string', 'max:50'], 'gender' => ['nullable', 'in:Male,Female'], 'email' => ['nullable', 'email', 'max:255']],
        'accounts' => ['code' => ['required', 'string', 'max:20'], 'name' => ['required', 'string', 'max:255'], 'type' => ['required', 'in:Asset,Liability,Equity,Income,Expense']],
        'journals' => ['reference' => ['required', 'string', 'max:100'], 'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'account_code' => ['required'], 'debit' => ['nullable', 'numeric', 'min:0'], 'credit' => ['nullable', 'numeric', 'min:0'], 'description' => ['required', 'string', 'max:255']],
    ];

    /** @var array<int, list<string>> */
    private array $problems = [];

    /** @return array{saved: int, problems: array<int, list<string>>} Problems by line of the file. */
    public function import(string $type, string $path, User $user): array
    {
        $rows = Csv::read($path, self::COLUMNS[$type], OpeningData::MAX_ROWS);
        $rules = self::RULES[$type] + ($type === 'guarantors' ? Guarantor::optionalRules() : []);
        $this->problems = array_map(fn (array $row) => Validator::make($row, $rules)->errors()->all(), $rows);
        $save = match ($type) {
            'groups' => $this->groups($rows),
            'group_members' => $this->members($rows),
            'guarantors' => $this->guarantors($rows),
            'staff' => $this->staff($rows, $user),
            'accounts' => $this->accounts($rows),
            'journals' => $this->journals($rows, $user),
        };
        if ($problems = array_filter($this->problems)) {
            return ['saved' => 0, 'problems' => $problems];
        }
        DB::transaction($save);

        return ['saved' => count($rows), 'problems' => []];
    }

    /** @param  array<int, array<string, ?string>>  $rows */
    private function groups(array $rows): callable
    {
        $this->unique($rows, 'code', Group::pluck('code'));
        $branches = $this->branches($rows);

        return function () use ($rows, $branches): void {
            foreach ($rows as $row) {
                Group::create(['code' => $row['code'], 'name' => $row['name'], 'description' => $row['description'], 'branch_id' => $branches[Str::upper((string) $row['branch_code'])] ?? null, 'institution_id' => Tenant::currentId(), 'is_active' => true]);
            }
        };
    }

    /** @param  array<int, array<string, ?string>>  $rows */
    private function members(array $rows): callable
    {
        $groups = Group::with('members:id')->get()->keyBy(fn (Group $group) => Str::upper((string) $group->code));
        $clients = $this->clients();
        $found = [];
        foreach ($rows as $line => $row) {
            $group = $groups->get(Str::upper((string) $row['group_code']));
            $matches = $clients[Str::upper((string) $row['client'])] ?? $clients[$this->digits($row['client'])] ?? [];
            if ($row['group_code'] && ! $group) {
                $this->problems[$line][] = "There is no team with code {$row['group_code']}.";
            }
            if ($row['client'] && count($matches) !== 1) {
                $this->problems[$line][] = $matches ? "More than one client has {$row['client']}. Use the client number." : "No client has the number, phone or ID {$row['client']}.";
            }
            if ($group && count($matches) === 1) {
                $key = $group->id.'-'.$matches[0];
                if (isset($found[$key]) || $group->members->contains('id', $matches[0])) {
                    $this->problems[$line][] = 'This client is in the team already.';
                }
                $found[$key] = [$group, $matches[0], $row['role']];
            }
        }

        return function () use ($found): void {
            foreach ($found as [$group, $clientId, $role]) {
                $group->members()->attach($clientId, array_filter(['role' => $role]));
            }
        };
    }

    /** @param  array<int, array<string, ?string>>  $rows */
    private function guarantors(array $rows): callable
    {
        $this->unique($rows, 'id_number', Guarantor::whereNotNull('id_number')->pluck('id_number'));

        return function () use ($rows): void {
            foreach ($rows as $row) {
                Guarantor::create(array_filter($row, fn ($value) => $value !== null) + ['institution_id' => Tenant::currentId(), 'is_active' => true]);
            }
        };
    }

    /** @param  array<int, array<string, ?string>>  $rows */
    private function staff(array $rows, User $user): callable
    {
        $this->unique($rows, 'emp_no', PayrollEmployee::pluck('emp_no'));
        $branches = $this->branches($rows);

        return function () use ($rows, $branches, $user): void {
            foreach ($rows as $row) {
                $employee = PayrollEmployee::create([
                    ...array_filter(collect($row)->except('branch_code')->all(), fn ($value) => $value !== null), 'emp_no' => $row['emp_no'] ?? PayrollEmployee::nextNumber(), 'status' => 'Active',
                    'branch_id' => $branches[Str::upper((string) $row['branch_code'])] ?? null, 'institution_id' => Tenant::currentId(), 'created_by' => $user->id,
                ]);
                $employee->addStatutoryPayheads($user->id);
            }
        };
    }

    /** @param  array<int, array<string, ?string>>  $rows */
    private function accounts(array $rows): callable
    {
        $this->unique($rows, 'code', Coa::pluck('code'));

        return function () use ($rows): void {
            foreach ($rows as $row) {
                Coa::create($row + ['normal_balance' => in_array($row['type'], ['Asset', 'Expense'], true) ? 'Debit' : 'Credit', 'is_active' => true, 'institution_id' => Tenant::currentId()]);
            }
        };
    }

    /**
     * Lines with one reference make one journal. They stay drafts, so somebody looks before they count.
     *
     * @param  array<int, array<string, ?string>>  $rows
     */
    private function journals(array $rows, User $user): callable
    {
        $accounts = Coa::where('is_active', true)->pluck('id', 'code');
        $kept = collect(app(ControlAccounts::class)->ids((int) $user->institution_id))->flip();
        foreach ($rows as $line => $row) {
            if ($row['account_code'] && ! $accounts->has($row['account_code'])) {
                $this->problems[$line][] = "There is no account {$row['account_code']}.";
            }
            if ($row['account_code'] && $accounts->has($row['account_code']) && $kept->has($accounts[$row['account_code']])) {
                $this->problems[$line][] = "Account {$row['account_code']} follows its own records, such as loans or savings, so no journal goes on it.";
            }
            if (((float) $row['debit'] > 0) === ((float) $row['credit'] > 0)) {
                $this->problems[$line][] = 'Write either a debit or a credit.';
            }
        }
        $entries = collect($rows)->map(fn (array $row, int $line) => $row + ['line' => $line])->groupBy('reference');
        foreach ($entries as $reference => $lines) {
            $first = $lines->first()['line'];
            if (round($lines->sum(fn (array $row) => (float) $row['debit'] - (float) $row['credit']), 2) !== 0.0) {
                $this->problems[$first][] = "Debits and credits of {$reference} are not equal.";
            }
            if ($lines->pluck('date')->unique()->count() > 1) {
                $this->problems[$first][] = "The lines of {$reference} have different dates.";
            }
        }

        return function () use ($entries, $accounts, $user): void {
            foreach ($entries as $reference => $lines) {
                $entry = JournalEntry::create(['entry_date' => $lines->first()['date'], 'description' => $reference.': '.$lines->first()['description'], 'status' => 'Draft', 'created_by' => $user->id, 'institution_id' => Tenant::currentId()]);
                $entry->lines()->createMany($lines->map(fn (array $row) => ['coa_id' => $accounts[$row['account_code']], 'debit' => (float) $row['debit'], 'credit' => (float) $row['credit'], 'memo' => $row['description']])->all());
            }
        };
    }

    /**
     * @param  array<int, array<string, ?string>>  $rows
     * @param  Collection<int, string|null>  $taken
     */
    private function unique(array $rows, string $column, Collection $taken): void
    {
        $seen = $taken->filter()->mapWithKeys(fn (string $value) => [Str::upper($value) => 'is already registered'])->all();
        foreach ($rows as $line => $row) {
            $value = Str::upper((string) $row[$column]);
            if ($value !== '' && isset($seen[$value])) {
                $this->problems[$line][] = "{$row[$column]} {$seen[$value]}.";
            }
            $seen[$value] ??= "is also on line {$line}";
        }
    }

    /**
     * @param  array<int, array<string, ?string>>  $rows
     * @return array<string, int>
     */
    private function branches(array $rows): array
    {
        $branches = Branch::pluck('id', 'code')->mapWithKeys(fn (int $id, string $code) => [Str::upper($code) => $id])->all();
        foreach ($rows as $line => $row) {
            if ($row['branch_code'] && ! isset($branches[Str::upper($row['branch_code'])])) {
                $this->problems[$line][] = "There is no branch with code {$row['branch_code']}.";
            }
        }

        return $branches;
    }

    /** @return array<string, list<int>> Client ids by number, phone and ID number. */
    private function clients(): array
    {
        $index = [];
        foreach (Client::get(['id', 'client_no', 'phone', 'id_number']) as $client) {
            foreach (array_unique(array_filter([Str::upper((string) $client->client_no), $this->digits($client->phone), Str::upper((string) $client->id_number)])) as $key) {
                $index[$key][] = $client->id;
            }
        }

        return $index;
    }

    private function digits(?string $phone): string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) >= 9 ? substr($digits, -9) : '';
    }
}
