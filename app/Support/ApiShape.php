<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Insurance\Policy;
use App\Models\Lead;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRecovery;
use App\Models\LoanRepayment;
use App\Models\RepaymentSchedule;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;

/** How records look to other systems, both when they ask and when we tell them. Changing a name here breaks them. */
class ApiShape
{
    /** @return array<string, mixed> */
    public static function client(Client $client): array
    {
        return [
            'client_no' => $client->client_no, 'first_name' => $client->first_name, 'middle_name' => $client->middle_name, 'last_name' => $client->last_name,
            'gender' => $client->gender, 'phone' => $client->phone, 'email' => $client->email, 'is_active' => (bool) $client->is_active, 'created_at' => $client->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function loan(Loan $loan, bool $withSchedule = false): array
    {
        $shape = [
            'loan_no' => $loan->loan_no, 'client_no' => $loan->client?->client_no, 'product' => $loan->product?->code ?? $loan->product?->name, 'status' => $loan->status,
            'applied_amount' => (float) $loan->applied_amount, 'approved_amount' => self::amount($loan->approved_amount), 'disbursed_amount' => self::amount($loan->disbursed_amount),
            'disbursed_on' => $loan->disbursement_date?->toDateString(), 'matures_on' => $loan->maturity_date?->toDateString(), 'closed_on' => $loan->closed_date?->toDateString(),
            'balance' => in_array($loan->status, ['Disbursed', 'Active'], true) ? (float) $loan->outstanding_balance : 0.0,
            'days_late' => $loan->daysOverdue(), 'classification' => $loan->classification, 'updated_at' => $loan->updated_at?->toIso8601String(),
        ];

        return $withSchedule ? $shape + ['schedule' => $loan->schedules()->orderBy('installment_no')->get()->map(fn (RepaymentSchedule $row): array => [
            'no' => $row->installment_no, 'due_on' => $row->due_date?->toDateString(), 'principal' => (float) $row->principal, 'interest' => (float) $row->interest, 'fees' => (float) $row->fees,
            'penalty' => (float) $row->penalty, 'paid' => (float) $row->paid_total, 'balance' => (float) $row->balance, 'status' => $row->status,
        ])->all()] : $shape;
    }

    /** @return array<string, mixed> */
    public static function payment(LoanRepayment $payment): array
    {
        return [
            'payment_no' => $payment->payment_no, 'paid_on' => $payment->payment_date?->toDateString(), 'amount' => (float) $payment->amount, 'principal' => (float) $payment->principal,
            'interest' => (float) $payment->interest, 'fees' => (float) $payment->fees, 'penalty' => (float) $payment->penalty, 'method' => $payment->payment_method, 'reversed' => $payment->reversed_at !== null,
        ];
    }

    /** @return array<string, mixed> */
    public static function recovery(LoanRecovery $recovery): array
    {
        return ['payment_no' => $recovery->receipt_no, 'paid_on' => $recovery->paid_on->toDateString(), 'amount' => (float) $recovery->amount, 'method' => $recovery->payment_method, 'reversed' => $recovery->reversed_at !== null];
    }

    /** @return array<string, mixed> */
    public static function product(LoanProduct $product): array
    {
        return [
            'code' => $product->code, 'name' => $product->name, 'interest_rate' => (float) $product->interest_rate, 'rate_frequency' => $product->rate_frequency, 'interest_method' => $product->interest_method,
            'min_amount' => self::amount($product->min_amount), 'max_amount' => self::amount($product->max_amount),
        ];
    }

    /** @return array<string, mixed> */
    public static function savings(SavingsAccount $account): array
    {
        return ['account_no' => $account->account_no, 'client_no' => $account->client?->client_no, 'product' => $account->product?->name, 'status' => $account->status, 'balance' => (float) $account->balance];
    }

    /** @return array<string, mixed> */
    public static function savingsMovement(SavingsTransaction $movement): array
    {
        return [
            'reference' => $movement->reference, 'on' => $movement->created_at?->toDateString(), 'type' => $movement->type, 'amount' => (float) $movement->amount, 'adds' => $movement->isCredit(),
            'balance_after' => (float) $movement->balance_after, 'method' => $movement->payment_method, 'description' => $movement->description, 'reversed' => $movement->reversed_at !== null,
        ];
    }

    /** @return array<string, mixed> */
    public static function branch(Branch $branch): array
    {
        return ['code' => $branch->code, 'name' => $branch->name, 'phone' => $branch->phone, 'address' => $branch->address];
    }

    /** @return array<string, mixed> */
    public static function lead(Lead $lead): array
    {
        return [
            'first_name' => $lead->first_name, 'last_name' => $lead->last_name, 'phone' => $lead->phone, 'email' => $lead->email, 'amount' => self::amount($lead->amount), 'tenor' => $lead->tenor,
            'purpose' => $lead->purpose, 'product' => $lead->product?->code, 'branch' => $lead->branch?->code, 'status' => $lead->status, 'created_at' => $lead->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function policy(Policy $policy): array
    {
        return [
            'policy_no' => $policy->policy_no, 'customer' => $policy->customer?->name, 'product' => $policy->product?->name, 'status' => $policy->stage(), 'starts_on' => $policy->starts_on->toDateString(), 'ends_on' => $policy->ends_on->toDateString(),
            'sum_insured' => (float) $policy->sum_insured, 'premium_owed' => $policy->balance(),
            'items' => $policy->items->map(fn ($item): array => ['description' => $item->description, 'identifier' => $item->identifier, 'sum_insured' => (float) $item->sum_insured])->all(),
        ];
    }

    private static function amount(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
