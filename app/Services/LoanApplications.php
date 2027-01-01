<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanProduct;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Opens an application, whoever asks: an officer, a draw on a credit line, or a borrower on their phone. */
class LoanApplications
{
    /** The age at which somebody can sign a contract. */
    public const ADULT = 18;

    public function __construct(private readonly LoanScheduleCalculator $calculator, private readonly LoanSchedules $schedules) {}

    /** @param  array<string, mixed>  $columns  What else is known about the application. */
    public function open(LoanProduct $product, Client $client, float $amount, int $tenor, array $columns, ?int $userId): Loan
    {
        $this->ensureMayBorrow($client);
        if ($product->gives === GoodsLoans::GOODS && ($columns['gives'] ?? null) !== GoodsLoans::GOODS) {
            throw ValidationException::withMessages(['product_id' => $product->name.' gives goods. Its applications are written at the office, with the seller and the goods.']);
        }
        $currency = $product->currency ?? Currencies::HOME;
        $loan = Loan::create([
            'currency' => $currency, 'fx_rate' => Currencies::rate($client->institution_id, $currency),
            ...$product->loanTerms(), ...$this->fees($product, $amount), 'application_date' => today()->toDateString(), 'branch_id' => $client->branch_id, ...$columns,
            'product_id' => $product->id, 'client_id' => $client->id, 'applied_amount' => $amount, 'approved_amount' => $amount, 'tenor' => $tenor, 'status' => 'Pending', 'institution_id' => $client->institution_id, 'created_by' => $userId,
            'loan_no' => 'LN-'.Institution::find($client->institution_id)?->code.'-'.str_pad((Loan::withoutGlobalScopes()->max('id') ?? 0) + 1, 6, '0', STR_PAD_LEFT),
        ]);
        $this->noteCharges($loan, $userId);
        $this->schedules->build($loan, $amount);
        AuditLog::record('CREATE', $loan, $loan->loan_no, 'Loan application submitted');

        return $loan;
    }

    /**
     * What a loan on this product would cost.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException when the product does not allow the amount or tenure
     */
    public function quote(LoanProduct $product, float $amount, int $tenor): array
    {
        $this->ensureWithinProduct($product, $amount, $tenor);

        $terms = ['tenor' => $tenor] + $product->loanTerms();
        $rows = $this->calculator->rows($amount, $terms);
        $fees = $this->fees($product, $amount);
        $net = $amount - array_sum($fees);

        return [
            'interest_method' => $product->interest_method === 'flat' ? 'Flat' : 'Declining balance',
            'tenor_unit' => $terms['tenor_unit'],
            'total_interest' => array_sum(array_column($rows, 'interest')),
            'total_repayable' => array_sum(array_column($rows, 'total')),
            ...$fees,
            'net_disbursement' => $net,
            'nominal_rate' => round($this->calculator->nominalAnnualRate($terms), 2),
            'effective_rate' => $this->calculator->effectiveAnnualRate($net, $this->calculator->lessDeposit($rows, $fees['security_deposit']), $terms),
            'rows' => $rows,
        ];
    }

    /** @param  string|null  $cover  Ours, or Own when the borrower brings a policy. @return array{processing_fee: float, insurance_fee: float, other_fees: float, security_deposit: float} */
    public function fees(?LoanProduct $product, float $amount, ?string $cover = null): array
    {
        return [
            'processing_fee' => round($amount * ($product?->processing_fee_pct ?? 0) / 100),
            'insurance_fee' => $cover === LoanCover::OWN ? 0.0 : round($amount * ($product?->insurance_pct ?? 0) / 100),
            'other_fees' => (float) $this->payoutCharges($product)->sum(fn (Charge $charge) => $charge->amountOn($amount)),
            'security_deposit' => round($amount * ($product?->deposit_pct ?? 0) / 100),
        ];
    }

    /** @return Collection<int, Charge> */
    private function payoutCharges(?LoanProduct $product): Collection
    {
        return Charge::usableOn('loan', Charge::AT_PAYOUT, $product?->id)->get();
    }

    /** Keep a note of each charge behind `other_fees`, so the ledger credits its own account at payout. */
    public function noteCharges(Loan $loan, ?int $userId): void
    {
        $loan->charges()->delete();

        foreach ($this->payoutCharges($loan->product) as $charge) {
            $loan->charges()->create([
                'reference_type' => 'loan', 'charge_id' => $charge->id, 'amount' => $charge->amountOn((float) $loan->approved_amount),
                'status' => 'Pending', 'institution_id' => $loan->institution_id, 'created_by' => $userId,
            ]);
        }
    }

    /** A minor may be a client and save, but only an adult can owe money. */
    public function ensureMayBorrow(Client $client): void
    {
        $problem = match (true) {
            ! $client->is_active => "{$client->full_name} is not an active client. Make them active first.",
            $client->date_of_birth && $client->date_of_birth->age < self::ADULT => "{$client->full_name} is {$client->date_of_birth->age} years old. Loans start at ".self::ADULT.'.',
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages(['client_id' => $problem]);
        }
    }

    /** A limit of zero means the product does not set one. */
    public function ensureWithinProduct(?LoanProduct $product, float $amount, int $tenor): void
    {
        if (! $product) {
            return;
        }

        $unit = $product->duration_unit ?? 'months';
        $errors = array_filter([
            'applied_amount' => match (true) {
                $product->min_amount > 0 && $amount < $product->min_amount => 'The minimum for this product is TZS '.number_format((float) $product->min_amount).'.',
                $product->max_amount > 0 && $amount > $product->max_amount => 'The maximum for this product is TZS '.number_format((float) $product->max_amount).'.',
                default => null,
            },
            'tenor' => match (true) {
                $tenor < max(1, (int) $product->min_duration) => 'The shortest tenure for this product is '.max(1, (int) $product->min_duration)." {$unit}.",
                $product->max_duration > 0 && $tenor > $product->max_duration => "The longest tenure for this product is {$product->max_duration} {$unit}.",
                $tenor <= max((int) $product->grace_period_principal, (int) $product->grace_period_interest) => 'The tenure must be longer than the grace period.',
                default => null,
            },
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
