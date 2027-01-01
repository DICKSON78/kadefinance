<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Support\Tenant;
use Illuminate\Support\Collection;

/**
 * How much a borrower starts with and how it grows: a new borrower starts small, more is lent only to somebody
 * whose profile is complete and who paid well, and the same kind of loan is not given twice at a time.
 */
class LoanLadder
{
    public const SETTING = 'loan_ladder';

    public const REPEATS = ['product' => 'Not the same kind of loan twice', 'any' => 'Only one loan at a time, of any kind', 'allow' => 'Allowed'];

    /** What a new borrower starts with, until the institution chooses its own. */
    private const START = ['repeat' => 'product', 'first' => 500000.0, 'complete' => 100];

    /** A new borrower who saves this part of the starting amount, or is a client this long, starts higher. */
    private const SAVES = 0.1;

    private const KNOWN_MONTHS = 6;

    private const OPEN = ['Pending', 'Approved_Level1', 'Approved', 'Disbursed', 'Active'];

    private const LENT = ['Disbursed', 'Active', 'Paid', 'Written_Off'];

    public function __construct(private readonly ClientCare $care, private readonly ClientProfile $profiles) {}

    /** @return array{repeat: string, first: float, complete: int} `first` 0 is no limit, `complete` is the profile a larger loan needs. */
    public static function settings(int $institutionId): array
    {
        return [...self::START, ...(json_decode((string) InstitutionSetting::getValue($institutionId, self::SETTING), true) ?: [])];
    }

    /** @param  array<string, mixed>  $settings */
    public function save(int $institutionId, array $settings): void
    {
        InstitutionSetting::setValue($institutionId, self::SETTING, (string) json_encode([...self::settings($institutionId), ...$settings]));
        AuditLog::record('UPDATE', Tenant::institution(), 'LIMITS', 'Changed the steps of amounts for borrowers');
    }

    /**
     * The most this client may get, with a complete profile and without one. Null is no limit.
     *
     * @return array{new: bool, last: float, steady: float|null, raised: float|null, paysWell: bool}
     */
    public function of(Client $client): array
    {
        $rules = self::settings((int) $client->institution_id);
        $growth = 1 + ClientCare::rules((int) $client->institution_id)['growth'] / 100;
        $first = (float) $rules['first'];
        // Parts of a credit line were agreed with the line.
        $lent = $client->loans->whereIn('status', self::LENT)->whereNull('credit_line_id')->sortByDesc('id');

        if ($lent->isEmpty()) {
            $known = (float) $client->savingsAccounts->where('status', 'Active')->sum('balance') >= $first * self::SAVES ? 1 : 0;
            $known += $client->created_at?->lte(now()->subMonths(self::KNOWN_MONTHS)) ? 1 : 0;
            $step = fn (int $met): ?float => $first > 0 ? $this->round($first * (1 + ($growth - 1) * $met)) : null;

            return ['new' => true, 'last' => 0.0, 'steady' => $step($known), 'raised' => $step($known + 1), 'paysWell' => false];
        }
        $last = (float) $lent->max('approved_amount');
        $paysWell = $lent->where('status', 'Written_Off')->isEmpty() && $this->care->paidWell($lent->first());

        return [
            'new' => false, 'last' => $last, 'steady' => $last, 'paysWell' => $paysWell,
            'raised' => match (true) {
                $first <= 0 => null,
                $paysWell => max($this->round($last * $growth), $first),
                default => $last,
            },
        ];
    }

    /** Why this loan cannot be given at all. Nothing means it may go on. */
    public function whyNot(Loan $loan, float $amount, ?int $percent = null): ?string
    {
        if ($loan->credit_line_id || ! $loan->client) {
            return null;
        }
        $rules = self::settings((int) $loan->client->institution_id);
        $other = $this->open($loan->client, $loan)->first(fn (Loan $one): bool => $rules['repeat'] === 'any' || ($rules['repeat'] === 'product' && $one->product_id === (int) $loan->product_id));
        if ($other) {
            return "{$loan->client->full_name} already has loan {$other->loan_no}".($rules['repeat'] === 'product' ? ' of this kind' : '').'. Finish it first, or clear it with the new loan.';
        }
        $step = $this->of($loan->client);
        $percent ??= $this->profiles->of($loan->client)['percent'];

        return ! $step['new'] && $percent < $rules['complete'] && $amount > $step['last']
            ? "The profile of {$loan->client->full_name} is {$percent}% complete. A larger loan needs {$rules['complete']}%, so they may get TZS ".number_format($step['last']).' at most, as before.' : null;
    }

    /** What only a director may go beyond, with a written reason. */
    public function caution(Loan $loan, float $amount): ?string
    {
        // A product with steps of its own follows those.
        if ($loan->credit_line_id || ! $loan->client || $loan->product?->cycle_limits) {
            return null;
        }
        $step = $this->of($loan->client);
        $isComplete = $this->profiles->of($loan->client)['percent'] >= self::settings((int) $loan->client->institution_id)['complete'];
        $most = $isComplete ? $step['raised'] : $step['steady'];
        if ($most === null) {
            return null;
        }
        // The smallest loan of the product is always open to a new borrower.
        $most = $step['new'] ? max($most, (float) $loan->product?->min_amount) : $most;

        return $amount > $most ? match (true) {
            $step['new'] => 'A new borrower starts with TZS '.number_format($most).' at most.',
            $step['paysWell'] => 'The next step for this borrower is TZS '.number_format($most).' at most.',
            default => 'The last loan was not repaid on time up to its end, so the borrower stays at TZS '.number_format($most).'.',
        } : null;
    }

    /** @return Collection<int, Loan> Loans asked for or running, other than this one and the one it clears. */
    public function open(Client $client, ?Loan $except = null): Collection
    {
        // A loan that waits behind this one does not stop it: only one of them can be approved.
        $counted = $except?->exists ? ['Approved', 'Disbursed', 'Active'] : self::OPEN;

        return $client->loans->whereIn('status', $counted)->whereNull('credit_line_id')->whereNotIn('id', array_filter([$except?->id, $except?->refinances_loan_id]))->values()->toBase();
    }

    private function round(float $amount): float
    {
        return floor($amount / 10000) * 10000;
    }
}
