<?php

namespace Tests\Concerns;

use App\Models\Client;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\User;
use App\Services\ClientProfile;
use App\Services\LoanLadder;
use App\Services\LoanPapers;
use App\Services\MoneyAccounts;
use App\Services\Stamp;
use App\Support\ChartOfAccounts;

trait CreatesLendingData
{
    protected function createInstitution(string $code = 'TST'): Institution
    {
        $institution = Institution::create(['name' => "MFI {$code}", 'code' => $code, 'is_active' => true]);
        ChartOfAccounts::ensureFor($institution->id);
        // Papers are tested in LoanPapersTest; every other loan goes ahead without them.
        InstitutionSetting::setValue($institution->id, LoanPapers::SETTING, '{}');
        // How complete a profile must be is tested in ClientProfileTest.
        InstitutionSetting::setValue($institution->id, ClientProfile::SETTING, '0');
        // First loans and larger ones are tested in LoanLadderTest.
        InstitutionSetting::setValue($institution->id, LoanLadder::SETTING, json_encode(['repeat' => 'allow', 'first' => 0, 'complete' => 0]));
        // Whether the money is there is tested in MoneyTest.
        InstitutionSetting::setValue($institution->id, MoneyAccounts::SETTING, '0');
        InstitutionSetting::setValue($institution->id, Stamp::SETTING, json_encode(['stamp' => 'letters/stamp.png']));

        return $institution;
    }

    protected function createStaff(?Institution $institution, string $accountType): User
    {
        $username = strtolower(str_replace(' ', '_', $accountType)).'_'.uniqid();

        return User::create([
            'name' => $accountType,
            'username' => $username,
            'email' => $username.'@test.example',
            'password' => bcrypt('password'),
            'account_type' => $accountType,
            'institution_id' => $institution?->id,
            'is_active' => true,
        ]);
    }

    /**
     * A payout sent to a bank account that nobody else received money in.
     *
     * @return array<string, string>
     */
    protected function toBank(): array
    {
        return ['payment_method' => 'Bank', 'payout_provider' => 'crdb', 'payout_account' => '0150'.random_int(100000000, 999999999), 'payout_name' => 'Bob Client', 'payout_reference' => 'FT'.uniqid()];
    }

    protected function createClient(Institution $institution): Client
    {
        return Client::create([
            'client_no' => 'CUS-'.uniqid(),
            'id_number' => 'T-'.uniqid(),
            'first_name' => 'Bob',
            'last_name' => 'Client',
            'gender' => 'Male',
            'phone' => '0712345678',
            'institution_id' => $institution->id,
            'is_active' => true,
        ]);
    }

    protected function createLoanProduct(Institution $institution, array $attributes = []): LoanProduct
    {
        return LoanProduct::create([
            'name' => 'Group Loan',
            'code' => 'GRP-'.$institution->code,
            'interest_rate' => 10,
            'rate_frequency' => 'monthly',
            'interest_method' => 'flat',
            'repayment_frequency' => 'monthly',
            'institution_id' => $institution->id,
            'is_active' => true,
            ...$attributes,
        ]);
    }

    /** A 300,000 loan over 3 months, flat 10% a month, without a schedule. */
    protected function createLoan(Institution $institution, array $attributes = []): Loan
    {
        $product = isset($attributes['product_id'])
            ? LoanProduct::withoutGlobalScopes()->findOrFail($attributes['product_id'])
            : $this->createLoanProduct($institution);

        return Loan::create([
            ...$product->loanTerms(),
            'loan_no' => 'LN-'.uniqid(),
            'product_id' => $product->id,
            'client_id' => $this->createClient($institution)->id,
            'applied_amount' => 300000,
            'approved_amount' => 300000,
            'tenor' => 3,
            'interest_rate' => 10,
            'status' => 'Pending',
            'institution_id' => $institution->id,
            ...$attributes,
        ]);
    }

    /** The same loan paid out one month ago: three installments of 100,000 + 30,000 interest. */
    protected function createDisbursedLoan(Institution $institution, array $attributes = []): Loan
    {
        $start = today()->subMonthNoOverflow();
        $loan = $this->createLoan($institution, [
            'status' => 'Disbursed',
            'disbursed_amount' => 300000,
            'disbursement_date' => $start->toDateString(),
            ...$attributes,
        ]);

        foreach ([1, 2, 3] as $number) {
            $loan->schedules()->create([
                'installment_no' => $number,
                // Counted from today, so that the first one is due today also on the 31st.
                'start_date' => today()->addMonthsNoOverflow($number - 2)->toDateString(),
                'due_date' => today()->addMonthsNoOverflow($number - 1)->toDateString(),
                'principal' => 100000,
                'interest' => 30000,
                'fees' => 0,
                'penalty' => 0,
                'total' => 130000,
                'balance' => 130000,
                'paid_total' => 0,
                'status' => 'Pending',
            ]);
        }

        return $loan;
    }

    /**
     * Assert the single journal of a movement posts exactly these amounts, positive for debit.
     *
     * @param  array<string|int, float>  $expected  Account code => debit minus credit.
     */
    protected function assertJournal(array $expected, string $type, ?int $id = null): void
    {
        $entry = JournalEntry::withoutGlobalScopes()
            ->where('reference_type', $type)
            ->when($id, fn ($query) => $query->where('reference_id', $id))
            ->sole();

        $actual = $entry->lines()->withoutGlobalScopes()->with(['coa' => fn ($query) => $query->withoutGlobalScopes()])->get()
            ->groupBy(fn ($line) => $line->coa->code)->map(fn ($lines) => (float) $lines->sum('debit') - (float) $lines->sum('credit'))->all();

        $this->assertEqualsCanonicalizing(array_keys($expected), array_keys($actual));
        foreach ($expected as $code => $amount) {
            $this->assertEqualsWithDelta($amount, $actual[$code], 0.001, "Account {$code}");
        }
        $this->assertEqualsWithDelta(0, array_sum($actual), 0.001);
        $this->assertSame('Posted', $entry->status);
    }
}
