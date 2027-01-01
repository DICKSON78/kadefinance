<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Support\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * How much a borrower starts with and how it grows: a new borrower starts small, more is lent only to somebody
 * whose profile is complete and who paid well, and the same kind of loan is not given twice at a time.
 */
class LoanLadder
{
    public const SETTING = 'loan_ladder';

    public const REPEATS = ['product' => 'Not the same kind of loan twice', 'any' => 'Only one loan at a time, of any kind', 'allow' => 'Allowed'];

    /** What a new borrower starts with, until the institution chooses its own. */
    private const START = ['repeat' => 'product', 'first' => 500000.0, 'complete' => 100, 'saves' => 10, 'months' => 6];

    private const OPEN = ['Pending', 'Approved_Level1', 'Approved', 'Disbursed', 'Active'];

    private const LENT = ['Disbursed', 'Active', 'Paid', 'Written_Off'];

    public function __construct(private readonly ClientCare $care, private readonly ClientProfile $profiles) {}

    /**
     * `first` 0 is no limit, and `complete` is the profile a larger loan needs. A new borrower who saves `saves` percent
     * of the starting amount, or is a client for so many `months`, starts a step higher; 0 leaves that out.
     *
     * @return array{repeat: string, first: float, complete: int, saves: int, months: int}
     */
    public static function settings(int $institutionId): array
    {
        return [...self::START, ...(json_decode((string) InstitutionSetting::getValue($institutionId, self::SETTING), true) ?: [])];
    }

    /** @return array<string, list<mixed>> What the form `loans._ladder_fields` sends; a form without it changes nothing. */
    public static function formRules(): array
    {
        $number = fn (int $most): array => ['sometimes', 'required', 'integer', 'between:0,'.$most];

        return [
            'ladder_repeat' => ['sometimes', 'required', Rule::in(array_keys(self::REPEATS))], 'ladder_first' => ['sometimes', 'required', 'numeric', 'between:0,1000000000'],
            'ladder_profile' => $number(100), 'ladder_complete' => $number(100), 'ladder_growth' => $number(200), 'ladder_saves' => $number(100), 'ladder_months' => $number(120),
        ];
    }

    /** @return array<string, int|float|string> What the form shows, every institution its own. */
    public static function formValues(int $institutionId): array
    {
        $rules = self::settings($institutionId);

        return [
            'ladder_repeat' => $rules['repeat'], 'ladder_first' => (float) $rules['first'], 'ladder_complete' => $rules['complete'], 'ladder_saves' => $rules['saves'], 'ladder_months' => $rules['months'],
            'ladder_profile' => ClientProfile::needed($institutionId), 'ladder_growth' => ClientCare::rules($institutionId)['growth'],
        ];
    }

    /** @param  array<string, mixed>  $sent  Validated with formRules(). */
    public function saveForm(int $institutionId, array $sent): void
    {
        $sent = array_intersect_key($sent, self::formRules());
        $old = self::formValues($institutionId);
        $new = array_map(fn (mixed $value, string $key): int|float|string => match ($key) {
            'ladder_repeat' => (string) $value, 'ladder_first' => (float) $value, default => (int) $value
        }, $sent, array_keys($sent));
        $new = [...$old, ...array_combine(array_keys($sent), $new)];
        if ($new === $old) {
            return;
        }
        DB::transaction(function () use ($institutionId, $old, $new): void {
            InstitutionSetting::setValue($institutionId, self::SETTING, (string) json_encode([
                'repeat' => $new['ladder_repeat'], 'first' => $new['ladder_first'], 'complete' => $new['ladder_complete'], 'saves' => $new['ladder_saves'], 'months' => $new['ladder_months'],
            ]));
            InstitutionSetting::setValue($institutionId, ClientProfile::SETTING, (string) $new['ladder_profile']);
            if ($new['ladder_growth'] !== $old['ladder_growth']) {
                $this->care->saveRules($institutionId, ['growth' => $new['ladder_growth']] + ClientCare::rules($institutionId));
            }
            $changes = array_filter($new, fn (mixed $value, string $key): bool => $value !== $old[$key], ARRAY_FILTER_USE_BOTH);
            AuditLog::record('UPDATE', Tenant::institution(), 'LIMITS', 'Changed who may get a loan: '.implode(', ', array_map(fn (string $key): string => substr($key, 7).' from '.$old[$key].' to '.$new[$key], array_keys($changes))));
        });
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
            $known = ($rules['saves'] > 0 && (float) $client->savingsAccounts->where('status', 'Active')->sum('balance') >= $first * $rules['saves'] / 100 ? 1 : 0)
                + ($rules['months'] > 0 && $client->created_at?->lte(now()->subMonths($rules['months'])) ? 1 : 0);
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
