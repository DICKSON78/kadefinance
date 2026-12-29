<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Loan;

/** A message with places that are filled in for each person, such as {name}. */
class MessageText
{
    /** Place => what it stands for. */
    public const PLACES = [
        'name' => 'First name', 'full_name' => 'Full name', 'client_no' => 'Client number', 'institution' => 'Your institution', 'branch' => 'Branch', 'branch_phone' => 'Phone of the branch',
        'loan_no' => 'Loan number', 'loan_amount' => 'Amount of the loan', 'balance' => 'What is still owed', 'amount_late' => 'What is late', 'days_late' => 'Days late',
        'next_due' => 'Date of the next installment', 'next_amount' => 'Amount of the next installment', 'officer' => 'Loan officer', 'amount' => 'Amount of the payment', 'savings' => 'Savings balance',
    ];

    /** Places that need a loan. */
    private const OF_LOAN = ['loan_no', 'loan_amount', 'balance', 'amount_late', 'days_late', 'next_due', 'next_amount', 'officer'];

    /** @return list<string> Places in the text that we do not know. */
    public static function unknown(string $text): array
    {
        preg_match_all('/\{([^{}]*)\}/', $text, $found);

        return array_values(array_diff(array_unique($found[1]), array_keys(self::PLACES)));
    }

    public static function needsLoan(string $text): bool
    {
        return collect(self::OF_LOAN)->contains(fn (string $place) => str_contains($text, '{'.$place.'}'));
    }

    /** @param  array<string, float|string>  $more */
    public static function fill(string $text, Client $client, ?Loan $loan = null, array $more = [], bool $isHtml = false): string
    {
        return preg_replace_callback('/\{(\w+)\}/', function (array $found) use ($client, $loan, $more, $isHtml): string {
            $value = (string) ($more[$found[1]] ?? self::value($found[1], $client, $loan));

            return $isHtml ? e($value) : $value;
        }, $text);
    }

    private static function value(string $place, Client $client, ?Loan $loan): string
    {
        $money = fn (float $amount): string => 'TZS '.number_format($amount);
        $late = fn () => $loan?->schedules->filter(fn ($row) => $row->balance > 0 && $row->due_date?->lt(today()));
        $next = fn () => $loan?->schedules->filter(fn ($row) => $row->balance > 0 && $row->due_date?->gte(today()))->sortBy('due_date')->first();

        return match ($place) {
            'name' => (string) $client->first_name,
            'full_name' => $client->full_name,
            'client_no' => (string) $client->client_no,
            'institution' => (string) $client->institution?->name,
            'branch' => (string) $client->branch?->name,
            'branch_phone' => (string) $client->branch?->phone,
            'savings' => $money((float) $client->savingsAccounts->sum('balance')),
            'loan_no' => (string) $loan?->loan_no,
            'loan_amount' => $loan ? $money((float) ($loan->disbursed_amount ?? $loan->approved_amount ?? $loan->applied_amount)) : '',
            'balance' => $loan ? $money((float) $loan->outstanding_balance) : '',
            'amount_late' => $loan ? $money((float) $late()->sum('balance')) : '',
            'days_late' => $loan ? (string) ($late()->min('due_date')?->diffInDays(today()) ?? 0) : '',
            'next_due' => (string) $next()?->due_date->format('d/m/Y'),
            'next_amount' => $next() ? $money((float) $next()->balance) : '',
            'officer' => (string) $loan?->loanOfficer?->name,
            default => '',
        };
    }
}
