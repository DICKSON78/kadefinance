<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\LoanOffer;
use App\Models\RepaymentSchedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * An approved loan is an offer until the borrower agrees to its terms. They do so on the client page, after
 * a code sent to their phone. What they agreed to is kept word for word; when a term changes, they are asked again.
 */
class LoanOffers
{
    public const NEEDED = 'offer_needed';

    public function __construct(private readonly SmsService $sms) {}

    /** Whether a loan is paid out only after the borrower agreed. */
    public static function isNeeded(int $institutionId): bool
    {
        return InstitutionSetting::getValue($institutionId, self::NEEDED) === '1' && InstitutionSetting::getValue($institutionId, 'portal_on') === '1';
    }

    /** @return array<string, string> The terms in the order they are read. The names are translated on the page. */
    public function terms(Loan $loan): array
    {
        $rows = $loan->schedules()->withoutGlobalScopes()->orderBy('installment_no')->get();
        $money = fn (float $amount): string => $loan->say($amount);

        return [
            'Loan amount' => $money((float) $loan->approved_amount),
            'Kept for fees' => $money($loan->deductions() - (float) $loan->security_deposit),
            ...((float) $loan->security_deposit > 0 ? ['Deposit kept, given back at the end' => $money((float) $loan->security_deposit)] : []),
            'You receive' => $money((float) $loan->approved_amount - $loan->deductions()),
            ...($loan->refinances ? ['Less what is still owed on' => $loan->refinances->loan_no] : []),
            'Interest' => $loan->rate_description,
            'Installments' => (string) $rows->count(),
            'Largest installment' => $money((float) $rows->max('total')),
            'You pay back in all' => $money((float) $rows->sum(fn (RepaymentSchedule $row) => $row->principal + $row->interest + $row->fees)),
            'If you pay late' => $loan->penalty_description,
        ];
    }

    /** The same terms in the language of the page. What is kept and sealed does not depend on it. */
    public function say(string $value): string
    {
        return app()->getLocale() !== 'sw' ? $value : strtr($value, [
            'per year' => 'kwa mwaka', 'per month' => 'kwa mwezi', 'for the whole loan' => 'kwa mkopo wote', 'declining balance' => 'kwa salio linalopungua', 'flat' => 'kwa kiasi chote cha mkopo', 'follows' => 'inafuata',
            'None' => 'Hakuna', 'once per late installment' => 'mara moja kwa kila rejesho lililochelewa', 'per 30 days on the unpaid principal of a late installment' => 'kwa siku 30 kwenye mkopo wa rejesho lililochelewa',
        ]);
    }

    /** The last answer, when it still fits the terms of today. */
    public function answer(Loan $loan): ?LoanOffer
    {
        $last = LoanOffer::withoutGlobalScopes()->where('loan_id', $loan->id)->latest('id')->first();

        return $last && $last->isUntouched() && $this->isSame($last->terms, $this->terms($loan), $loan->isForeign()) ? $last : null;
    }

    /**
     * On a loan in another currency the shillings behind an amount move every day, which can turn its last cent.
     *
     * @param  array<string, string>  $agreed
     * @param  array<string, string>  $now
     */
    private function isSame(array $agreed, array $now, bool $isForeign): bool
    {
        if ($agreed == $now || ! $isForeign) {
            return $agreed == $now;
        }
        $words = fn (string $text): string => preg_replace('/[\d.,]+/', '#', $text);
        $figures = fn (string $text): array => array_map(fn (string $figure): float => (float) str_replace(',', '', $figure), preg_match_all('/\d[\d.,]*/', $text, $found) ? $found[0] : []);

        return array_keys($agreed) === array_keys($now) && collect($agreed)->every(fn (string $text, string $term): bool => $words($text) === $words($now[$term])
            && collect($figures($text))->zip($figures($now[$term]))->every(fn ($pair): bool => abs($pair[0] - $pair[1]) < 0.025));
    }

    /** @param  string  $seen  Fingerprint of the terms on the page; other terms are not agreed to. */
    public function record(Loan $loan, Client $client, bool $isAgreed, string $seen, ?string $reason, ?string $ip, ?string $device): LoanOffer
    {
        $offer = DB::transaction(function () use ($loan, $client, $isAgreed, $seen, $reason, $ip, $device): LoanOffer {
            $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            if ($loan->status !== 'Approved' || $loan->client_id !== $client->id) {
                throw new \DomainException('This loan does not wait for an answer.');
            }
            $terms = $this->terms($loan);
            if (! hash_equals($this->mark($terms), $seen)) {
                throw new \DomainException('The terms were changed. Read them again.');
            }
            if ($this->answer($loan)?->is_agreed) {
                throw new \DomainException('This was already agreed to.');
            }
            $offer = new LoanOffer(['institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'client_id' => $client->id, 'is_agreed' => $isAgreed, 'terms' => $terms, 'code' => Str::upper(Str::random(12)),
                'phone' => $client->phone, 'ip' => $ip, 'device' => Str::limit((string) $device, 250, ''), 'reason' => $reason, 'answered_at' => now()->startOfSecond()]);
            $offer->seal = $offer->fingerprint();
            $offer->save();
            AuditLog::record($isAgreed ? 'AGREE' : 'DECLINE', $loan, $loan->loan_no, $client->full_name.($isAgreed ? ' agreed to the terms' : ' did not want the loan').' on the client page'.($reason ? ': '.$reason : ''));

            return $offer;
        });
        app(Alerts::class)->offerAnswered($offer);

        return $offer;
    }

    /** @param  array<string, string>  $terms */
    public function mark(array $terms): string
    {
        return hash_hmac('sha256', (string) json_encode($terms), (string) config('app.key'));
    }

    /** Tells the borrower that an answer is waited for. */
    public function invite(Loan $loan): void
    {
        $client = $loan->client;
        if (! self::isNeeded($loan->institution_id) || blank($client?->phone)) {
            return;
        }
        $text = __('Your loan of TZS :amount was approved. Read the terms and answer here: :link', ['amount' => number_format((float) $loan->approved_amount), 'link' => route('portal.sign_in', $loan->institution->code)], 'sw');
        defer(fn () => $this->sms->send($client->phone, $text, $loan->institution_id, $loan));
    }

    public function ensureAgreed(Loan $loan): void
    {
        if (self::isNeeded($loan->institution_id) && ! $this->answer($loan)?->is_agreed) {
            throw new \DomainException('The borrower has not agreed to the terms of this loan on the client page yet.');
        }
    }
}
