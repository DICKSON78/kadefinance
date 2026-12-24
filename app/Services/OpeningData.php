<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\RepaymentSchedule;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Brings the records of an institution over from another system or a spreadsheet. A file is
 * taken whole or not at all: every problem is listed with its line, and nothing is written
 * until there is none.
 */
class OpeningData
{
    public const MAX_ROWS = 2000;

    /** Columns of each file: name => whether it must be filled in. */
    public const COLUMNS = [
        'clients' => [
            'first_name' => true, 'last_name' => true, 'gender' => true, 'phone' => true, 'middle_name' => false, 'id_type' => false, 'id_number' => false,
            'date_of_birth' => false, 'address' => false, 'occupation' => false, 'monthly_income' => false, 'monthly_expenses' => false,
            'next_of_kin_name' => false, 'next_of_kin_phone' => false, 'branch_code' => false,
        ],
        'loans' => [
            'client' => true, 'product_code' => true, 'original_amount' => true, 'disbursed_on' => true, 'principal_left' => true,
            'installments_left' => true, 'next_due_date' => true, 'interest_left' => false, 'interest_rate' => false, 'purpose' => false,
        ],
        'savings' => ['client' => true, 'product_code' => true, 'balance' => true, 'opened_on' => false],
    ];

    public const EXAMPLES = [
        'clients' => ['Asha', 'Juma', 'Female', '0712000001', '', 'NIDA', '19900101000000000001', '1990-01-01', 'Mbezi, Dar es Salaam', 'Trader', '600000', '250000', 'Juma Ali', '0712000002', ''],
        'loans' => ['0712000001', 'BUS', '1000000', '2026-08-15', '600000', '3', '2027-01-15', '90000', '', 'Shop stock'],
        'savings' => ['0712000001', 'ORD', '150000', '2025-03-01'],
    ];

    private const RULES = [
        'clients' => [
            'first_name' => ['required', 'string', 'max:255'], 'last_name' => ['required', 'string', 'max:255'], 'middle_name' => ['nullable', 'string', 'max:255'],
            'gender' => ['required', 'in:Male,Female'], 'phone' => ['required', 'string', 'max:20', 'regex:/(\d\D*){9}/'], 'id_type' => ['nullable', 'string', 'max:255'], 'id_number' => ['nullable', 'string', 'max:255'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:today'], 'address' => ['nullable', 'string', 'max:255'], 'occupation' => ['nullable', 'string', 'max:255'],
            'monthly_income' => ['nullable', 'numeric', 'min:0'], 'monthly_expenses' => ['nullable', 'numeric', 'min:0'],
            'next_of_kin_name' => ['nullable', 'string', 'max:255'], 'next_of_kin_phone' => ['nullable', 'string', 'max:20'], 'branch_code' => ['nullable', 'string'],
        ],
        'loans' => [
            'client' => ['required'], 'product_code' => ['required'], 'original_amount' => ['required', 'numeric', 'min:1', 'gte:principal_left'], 'disbursed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'principal_left' => ['required', 'numeric', 'min:1'], 'installments_left' => ['required', 'integer', 'between:1,600'], 'next_due_date' => ['required', 'date_format:Y-m-d', 'after:disbursed_on'],
            'interest_left' => ['nullable', 'numeric', 'min:0'], 'interest_rate' => ['nullable', 'numeric', 'between:0,100'], 'purpose' => ['nullable', 'string', 'max:255'],
        ],
        'savings' => ['client' => ['required'], 'product_code' => ['required'], 'balance' => ['required', 'numeric', 'min:0'], 'opened_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']],
    ];

    /** @var array<int, list<string>> */
    private array $problems = [];

    public function __construct(private JournalPoster $journals, private LoanScheduleCalculator $calculator, private SavingsService $savings, private SubscriptionService $subscriptions) {}

    /**
     * @param  string  $asOf  The day the balances in the file are for. The opening journals carry it.
     * @return array{saved: int, problems: array<int, list<string>>} Problems by line of the file.
     */
    public function import(string $type, string $path, string $asOf, User $user): array
    {
        $rows = $this->read($type, $path);
        $this->problems = [];

        foreach ($rows as $line => $row) {
            $this->problems[$line] = Validator::make($row, self::RULES[$type])->errors()->all();
        }

        $ready = match ($type) {
            'clients' => $this->clients($rows),
            'loans' => $this->loans($rows),
            'savings' => $this->accounts($rows),
        };
        $problems = array_filter($this->problems);
        if ($problems) {
            return ['saved' => 0, 'problems' => $problems];
        }

        DB::transaction(function () use ($type, $ready, $asOf, $user): void {
            foreach ($ready as $record) {
                match ($type) {
                    'clients' => $this->saveClient($record, $user),
                    'loans' => $this->saveLoan($record, $asOf, $user),
                    'savings' => $this->saveAccount($record, $asOf, $user),
                };
            }
        });

        return ['saved' => count($ready), 'problems' => []];
    }

    /** @return array<int, array<string, ?string>> Rows by their line in the file. */
    private function read(string $type, string $path): array
    {
        $file = fopen($path, 'r');
        $first = (string) fgets($file);
        $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $header = array_map(fn ($name) => str_replace(' ', '_', strtolower(trim((string) $name))), str_getcsv(preg_replace('/^\xEF\xBB\xBF/', '', $first), $separator, escape: ''));

        $missing = array_diff(array_keys(array_filter(self::COLUMNS[$type])), $header);
        if ($missing) {
            throw new \DomainException('The first line of the file must name the columns. Missing: '.implode(', ', $missing).'.');
        }

        $rows = [];
        for ($line = 2; ($cells = fgetcsv($file, separator: $separator, escape: '')) !== false; $line++) {
            $cells = array_map(fn ($cell) => trim((string) $cell), $cells);
            if (implode('', $cells) === '') {
                continue;
            }
            foreach (array_keys(self::COLUMNS[$type]) as $name) {
                $place = array_search($name, $header, true);
                $value = $place === false ? '' : ($cells[$place] ?? '');
                $rows[$line][$name] = $value === '' ? null : (mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252'));
            }
            if (count($rows) > self::MAX_ROWS) {
                throw new \DomainException('A file may hold '.number_format(self::MAX_ROWS).' rows. Split it into parts.');
            }
        }
        fclose($file);

        if ($rows === []) {
            throw new \DomainException('The file has no rows under its first line.');
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, ?string>>  $rows
     * @return list<array<string, mixed>>
     */
    private function clients(array $rows): array
    {
        $branches = Branch::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]);
        $phones = $numbers = [];
        foreach (Client::get(['phone', 'id_number']) as $client) {
            $phones[$this->digits($client->phone)] = 'already registered';
            $numbers[strtoupper((string) $client->id_number)] = 'already registered';
        }

        $institution = Tenant::institution();
        if ($institution && $this->subscriptions->usage($institution)['clients_limit'] + count($rows) > $institution->limit('clients_limit')) {
            throw new \DomainException('Your plan allows '.number_format($institution->limit('clients_limit')).' clients. Upgrade the plan first.');
        }

        $ready = [];
        foreach ($rows as $line => $row) {
            $phone = $this->digits($row['phone']);
            $number = strtoupper((string) $row['id_number']);
            if ($phone && isset($phones[$phone])) {
                $this->problems[$line][] = "Phone {$row['phone']} is {$phones[$phone]}.";
            }
            if ($number !== '' && isset($numbers[$number])) {
                $this->problems[$line][] = "ID number {$row['id_number']} is {$numbers[$number]}.";
            }
            if ($row['branch_code'] && ! $branches->has(strtoupper($row['branch_code']))) {
                $this->problems[$line][] = "There is no branch with code {$row['branch_code']}.";
            }
            $phones[$phone] = $numbers[$number] = "also on line {$line}";
            $ready[] = [...collect($row)->except('branch_code')->all(), 'branch_id' => $row['branch_code'] ? $branches->get(strtoupper($row['branch_code'])) : null];
        }

        return $ready;
    }

    /**
     * @param  array<int, array<string, ?string>>  $rows
     * @return list<array<string, mixed>>
     */
    private function loans(array $rows): array
    {
        $products = LoanProduct::get()->keyBy(fn (LoanProduct $product) => strtoupper((string) $product->code));

        return $this->matched($rows, $products);
    }

    /**
     * @param  array<int, array<string, ?string>>  $rows
     * @return list<array<string, mixed>>
     */
    private function accounts(array $rows): array
    {
        $products = SavingsProduct::where('type', 'savings')->get()->keyBy(fn (SavingsProduct $product) => strtoupper((string) $product->code));

        return $this->matched($rows, $products);
    }

    /**
     * Find the client and the product each row names.
     *
     * @param  array<int, array<string, ?string>>  $rows
     * @return list<array<string, mixed>>
     */
    private function matched(array $rows, Collection $products): array
    {
        $index = [];
        foreach (Client::get(['id', 'client_no', 'phone', 'id_number', 'branch_id']) as $client) {
            foreach (array_unique(array_filter([strtoupper((string) $client->client_no), $this->digits($client->phone), strtoupper((string) $client->id_number)])) as $key) {
                $index[$key][] = $client;
            }
        }

        $ready = [];
        foreach ($rows as $line => $row) {
            $found = $index[strtoupper((string) $row['client'])] ?? $index[$this->digits($row['client'])] ?? [];
            if ($row['client'] && count($found) !== 1) {
                $this->problems[$line][] = $found ? "More than one client has {$row['client']}. Use the client number." : "No client has the number, phone or ID {$row['client']}.";
            }
            if ($row['product_code'] && ! $products->has(strtoupper($row['product_code']))) {
                $this->problems[$line][] = "There is no product with code {$row['product_code']}.";
            }
            $ready[] = [...$row, 'client' => $found[0] ?? null, 'product' => $products->get(strtoupper((string) $row['product_code']))];
        }

        return $ready;
    }

    /** @param  array<string, mixed>  $row */
    private function saveClient(array $row, User $user): void
    {
        $institution = Tenant::institution();

        Client::create([
            // A column left empty takes the usual value of a new client.
            ...array_filter($row, fn ($value) => $value !== null), 'is_active' => true, 'branch_id' => $row['branch_id'] ?? $user->branch_id, 'institution_id' => $institution?->id,
            'client_no' => 'CUS-'.($institution?->code ?? 'KADE').'-'.str_pad((string) ((Client::withoutGlobalScopes()->withTrashed()->max('id') ?? 0) + 1), 5, '0', STR_PAD_LEFT),
        ]);
    }

    /** @param  array<string, mixed>  $row */
    private function saveLoan(array $row, string $asOf, User $user): void
    {
        /** @var LoanProduct $product */
        $product = $row['product'];
        $count = (int) $row['installments_left'];
        $left = (float) $row['principal_left'];
        $terms = [...$product->loanTerms(), 'tenor' => $count, 'grace_period_principal' => 0, 'grace_period_interest' => 0];
        $terms['interest_rate'] = $row['interest_rate'] ?? $terms['interest_rate'];

        $loan = Loan::create([
            ...$terms,
            'loan_no' => 'LN-'.Tenant::institution()?->code.'-'.str_pad((string) ((Loan::withoutGlobalScopes()->max('id') ?? 0) + 1), 6, '0', STR_PAD_LEFT),
            'product_id' => $product->id, 'client_id' => $row['client']->id, 'client_type' => 'individual',
            'applied_amount' => $row['original_amount'], 'approved_amount' => $row['original_amount'], 'disbursed_amount' => $row['original_amount'],
            'application_date' => $row['disbursed_on'], 'approval_date' => $row['disbursed_on'], 'disbursement_date' => $row['disbursed_on'],
            'status' => 'Disbursed', 'purpose' => $row['purpose'], 'branch_id' => $row['client']->branch_id ?? $user->branch_id,
            'loan_officer_id' => null, 'created_by' => $user->id, 'institution_id' => Tenant::currentId(),
            'notes' => 'Brought over on '.$asOf.' with TZS '.number_format($left).' of the principal still owed.',
        ]);

        $rows = $this->calculator->rows($left, $terms);
        $interest = $row['interest_left'] === null ? null : (float) $row['interest_left'];
        $even = $interest === null ? 0 : floor($interest / count($rows));
        $next = Carbon::parse($row['next_due_date']);
        $due = null;

        foreach ($rows as $place => $installment) {
            $due = $this->calculator->date($next, $installment['period'] - 1, $loan->tenor_unit);
            // What the old system says is left counts, not what the product would charge today.
            $charge = $interest === null ? $installment['interest'] : ($place === count($rows) - 1 ? $interest - $even * (count($rows) - 1) : $even);
            RepaymentSchedule::create([
                'loan_id' => $loan->id, 'installment_no' => $installment['no'],
                'start_date' => $this->calculator->date($next, $installment['period'] - 2, $loan->tenor_unit)->toDateString(), 'due_date' => $due->toDateString(),
                'principal' => $installment['principal'], 'interest' => $charge, 'fees' => 0, 'penalty' => 0,
                'total' => $installment['principal'] + $charge, 'balance' => $installment['principal'] + $charge, 'paid_total' => 0, 'status' => 'Pending',
            ]);
        }
        $loan->update(['maturity_date' => $due->toDateString()]);
        $this->journals->post($this->journals->openingLoan($loan, $left, $asOf, $user->id));
    }

    /** @param  array<string, mixed>  $row */
    private function saveAccount(array $row, string $asOf, User $user): void
    {
        $account = SavingsAccount::create([
            'account_no' => 'ACC-'.str_pad((string) ((SavingsAccount::withoutGlobalScopes()->max('id') ?? 0) + 1), 6, '0', STR_PAD_LEFT),
            'client_id' => $row['client']->id, 'product_id' => $row['product']->id, 'balance' => 0, 'interest_rate' => $row['product']->interest_rate,
            'institution_id' => Tenant::currentId(), 'branch_id' => $row['client']->branch_id ?? $user->branch_id, 'status' => 'Active',
            'opened_at' => $row['opened_on'] ?? $asOf, 'created_by' => $user->id,
        ]);

        if ((float) $row['balance'] > 0) {
            $this->savings->bringOver($account, (float) $row['balance'], $asOf, $user->id);
        }
    }

    private function digits(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) >= 9 ? substr($digits, -9) : '';
    }
}
