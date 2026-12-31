<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\GatewayPayout;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\MoneySending;
use App\Support\MoneyPlaces;
use App\Support\Tenant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sends the money of a loan to a bank or a phone through the gateway account of the institution. The payout is
 * written into the books first and ordered after that, under a number of our own, so an order that is asked twice
 * is still one order. Only what the gateway itself says when asked decides whether the money arrived.
 */
class GatewayPayouts
{
    /** Setting that lets an institution send money this way. */
    public const SETTING = 'clickpesa_payouts';

    /** Setting with the largest single payout, in shillings. */
    public const LARGEST = 'clickpesa_largest_payout';

    /** The gateway takes one order a minute from each account. */
    private const PAUSE = 60;

    /** Minutes after which an order the gateway does not know was never taken. */
    private const FORGOTTEN = 15;

    private const ARRIVED = ['SUCCESS'];

    private const FAILED = ['FAILED', 'REFUNDED', 'REVERSED'];

    public function __construct(private readonly ClickpesaService $gateway, private readonly LoanPayouts $payouts, private readonly JournalPoster $journals) {}

    public function isOn(int $institutionId): bool
    {
        return InstitutionSetting::getValue($institutionId, self::SETTING) === '1' && $this->gateway->isConfigured($institutionId);
    }

    /**
     * Whose account it is, what sending costs and what the gateway account holds. No money moves.
     *
     * @param  array{payout_provider?: ?string, payout_account?: ?string, payout_name?: ?string}  $place
     * @return array{name: ?string, known: bool, same: bool, fee: float, held: ?float, bic: ?string}
     */
    public function look(Loan $loan, float $amount, string $method, array $place, string $reference = 'LOOK'): array
    {
        $this->ensureMay($loan, $amount, $method);
        $order = $this->order($loan->institution_id, $amount, $method, $place, $reference);
        try {
            $answer = $this->gateway->previewPayout($loan->institution_id, $method, collect($order)->except('accountName')->all());
        } catch (ConnectionException) {
            throw new \DomainException('ClickPesa could not be reached. Nothing was sent.');
        } catch (RequestException $problem) {
            throw new \DomainException('ClickPesa refused: '.$this->words($problem));
        }
        $name = data_get($answer, 'receiver.accountName') ?: null;
        $known = $name !== null && strtoupper((string) (data_get($answer, 'receiver.nameLookupStatus') ?? data_get($answer, 'nameLookupStatus') ?? 'RESOLVED')) !== 'UNAVAILABLE';
        $held = data_get($answer, 'balance');

        return ['name' => $name, 'known' => $known, 'same' => $known && self::isSameName($name, (string) ($place['payout_name'] ?? '')), 'fee' => round((float) data_get($answer, 'fee', 0), 2), 'held' => is_numeric($held) ? (float) $held : null, 'bic' => $order['bic'] ?? null];
    }

    /**
     * Writes the payout into the books with $book and orders the money.
     *
     * @param  array<string, ?string>  $place
     * @param  \Closure(array<string, ?string>): ?LoanAdjustment  $book  Books the payout; gives back the part when it is not the first one.
     */
    public function send(Loan $loan, float $amount, string $method, array $place, int $userId, \Closure $book): GatewayPayout
    {
        $reference = $this->reference($loan);
        $found = $this->look($loan, $amount, $method, $place, $reference);
        if (! $found['same'] && blank($place['payout_note'] ?? null)) {
            throw ValidationException::withMessages(['payout_note' => ($found['known'] ? 'The account belongs to '.$found['name'].', not to '.($place['payout_name'] ?? 'the name written').'.' : 'The bank or network did not say whose account this is.').' Write why it is sent there.']);
        }
        if ($found['held'] !== null && $found['held'] < $amount + $found['fee']) {
            throw new \DomainException('The ClickPesa account holds TZS '.number_format($found['held']).'. TZS '.number_format($amount + $found['fee']).' is needed with the fee.');
        }
        if (! Cache::add('gateway-payout.'.$loan->institution_id, 1, self::PAUSE)) {
            throw new \DomainException('ClickPesa takes one payout a minute. Try again in a moment.');
        }

        $payout = DB::transaction(function () use ($loan, $amount, $method, $place, $userId, $book, $reference, $found): GatewayPayout {
            $part = $book([...$place, 'method' => $method, 'payout_reference' => $reference]);
            $sending = MoneySending::where('loan_id', $loan->id)->where('reference', $reference)->sole();
            if (abs($sending->amount - $amount) >= 0.01) {
                throw new \DomainException('The amount changed while it was being paid out. Look at the loan and try again.');
            }

            return GatewayPayout::create([
                'institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'loan_adjustment_id' => $part?->id, 'money_sending_id' => $sending->id, 'order_reference' => $reference, 'method' => $method,
                'provider' => $place['payout_provider'] ?? null, 'bic' => $found['bic'], 'account_no' => $sending->account_no, 'account_name' => $place['payout_name'] ?? null, 'found_name' => $found['name'], 'amount' => $amount, 'fee' => $found['fee'], 'created_by' => $userId,
            ]);
        });

        return $this->place($payout, $place);
    }

    /** @param  array<string, ?string>  $place */
    private function place(GatewayPayout $payout, array $place): GatewayPayout
    {
        try {
            $answer = $this->gateway->createPayout($payout->institution_id, $payout->method, $this->order($payout->institution_id, $payout->amount, $payout->method, $place, $payout->order_reference));
        } catch (RequestException $problem) {
            // A refusal is final, except that the number is known: then the order is there already.
            if ($problem->response->clientError() && ! in_array($problem->response->status(), [408, 409, 429], true)) {
                return $this->fail($payout, 'ClickPesa refused: '.$this->words($problem));
            }
            Log::warning('Gateway payout has no clear answer', ['orderReference' => $payout->order_reference, 'status' => $problem->response->status()]);

            return $payout;
        } catch (\Throwable $problem) {
            // Nobody knows whether the order arrived. It is asked about later, never sent again.
            Log::warning('Gateway payout has no answer', ['orderReference' => $payout->order_reference, 'error' => $problem->getMessage()]);

            return $payout;
        }

        return $this->apply($payout, $answer);
    }

    /** Asks the gateway what became of an order. */
    public function ask(GatewayPayout $payout): GatewayPayout
    {
        Tenant::set($payout->institution_id);
        try {
            $answer = $this->gateway->queryPayout($payout->institution_id, $payout->order_reference);
        } catch (RequestException $problem) {
            if ($problem->response->status() === 404 && $payout->status === GatewayPayout::WAITING && $payout->created_at->lt(now()->subMinutes(self::FORGOTTEN))) {
                return $this->fail($payout, 'ClickPesa never received this order.');
            }

            return $payout;
        } catch (\Throwable $problem) {
            Log::warning('Gateway payout could not be asked about', ['orderReference' => $payout->order_reference, 'error' => $problem->getMessage()]);

            return $payout;
        }

        return ($answer['orderReference'] ?? null) === $payout->order_reference ? $this->apply($payout, $answer) : $payout;
    }

    /** Asks about every order that is not over, and for some days about those that arrived: banks also send money back later. */
    public function askAll(): int
    {
        $waiting = GatewayPayout::withoutGlobalScopes()->where(fn ($query) => $query->whereIn('status', [GatewayPayout::WAITING, GatewayPayout::ON_THE_WAY])->where('created_at', '<', now()->subMinute()))
            ->orWhere(fn ($query) => $query->where('status', GatewayPayout::ARRIVED)->where('created_at', '>', now()->subDays(3))->where('updated_at', '<', now()->subHours(12)))->oldest('updated_at')->limit(100)->get();
        foreach ($waiting as $payout) {
            Tenant::runAs($payout->institution_id, fn () => $this->ask($payout));
            $payout->touch();
        }

        return $waiting->count();
    }

    /** @param  array<string, mixed>  $answer  What the gateway said when it was asked. */
    private function apply(GatewayPayout $payout, array $answer): GatewayPayout
    {
        $status = strtoupper((string) ($answer['status'] ?? ''));
        if (in_array($status, self::FAILED, true)) {
            $payout->update(['gateway_status' => $status, 'gateway_id' => $answer['id'] ?? $payout->gateway_id]);

            return $this->fail($payout, trim((string) ($answer['notes'] ?? $answer['message'] ?? '')) ?: 'ClickPesa says '.strtolower($status).'.');
        }

        return DB::transaction(function () use ($payout, $answer, $status): GatewayPayout {
            $payout = GatewayPayout::withoutGlobalScopes()->whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if ($payout->isOver()) {
                return $payout;
            }
            $arrived = in_array($status, self::ARRIVED, true);
            $payout->update(['gateway_status' => $status ?: $payout->gateway_status, 'gateway_id' => $answer['id'] ?? $payout->gateway_id, 'fee' => is_numeric($answer['fee'] ?? null) ? (float) $answer['fee'] : $payout->fee,
                'asked' => $payout->asked + 1, 'status' => $arrived ? GatewayPayout::ARRIVED : ($status === '' ? $payout->status : GatewayPayout::ON_THE_WAY), 'settled_at' => $arrived ? now() : null]);
            if ($arrived) {
                $payout->sending?->update(['status' => MoneySending::RECEIVED, 'settled_at' => now(), 'settled_note' => 'ClickPesa says it arrived']);
                if ($payout->fee > 0) {
                    $this->journals->post($this->journals->gatewayFee($payout));
                }
                AuditLog::record('CONFIRM', $payout, $payout->loan?->loan_no, 'ClickPesa: TZS '.number_format($payout->amount).' arrived at '.MoneyPlaces::hidden($payout->account_no));
            }

            return $payout;
        });
    }

    /** The money stayed with us or came back, so the loan is taken back to where it was before the payout. */
    private function fail(GatewayPayout $payout, string $why): GatewayPayout
    {
        $failed = DB::transaction(function () use ($payout, $why): ?GatewayPayout {
            $payout = GatewayPayout::withoutGlobalScopes()->whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if ($payout->status === GatewayPayout::FAILED) {
                return null;
            }
            $payout->update(['status' => GatewayPayout::FAILED, 'message' => mb_substr($why, 0, 500), 'settled_at' => now()]);

            return $payout;
        });
        if (! $failed) {
            return $payout->refresh();
        }
        $payout = $failed;

        try {
            $reason = 'The money was not sent: '.mb_substr($why, 0, 200);
            $payout->part ? $this->payouts->cancelChange($payout->part, $reason, (int) $payout->created_by) : $this->payouts->undo($payout->loan, $reason, (int) $payout->created_by);
            $payout->sending?->update(['settled_note' => mb_substr($why, 0, 255)]);
        } catch (\DomainException $problem) {
            // Payments or deliveries came after it: a person has to decide.
            $payout->sending?->update(['status' => MoneySending::NOT_RECEIVED, 'settled_at' => now(), 'settled_note' => mb_substr($why, 0, 255)]);
            Log::warning('A failed gateway payout could not be taken back', ['orderReference' => $payout->order_reference, 'error' => $problem->getMessage()]);
        }
        AuditLog::record('ALERT', $payout, $payout->loan?->loan_no, mb_substr('ClickPesa did not send TZS '.number_format($payout->amount).': '.$why, 0, 255));
        app(Alerts::class)->moneyNotSent($payout);

        return $payout;
    }

    private function ensureMay(Loan $loan, float $amount, string $method): void
    {
        if (! $this->isOn($loan->institution_id)) {
            throw new \DomainException('Sending through ClickPesa is not switched on in Settings.');
        }
        if (! in_array($method, ['Bank', 'Mobile_Money'], true)) {
            throw new \DomainException('ClickPesa sends to banks and phones only.');
        }
        if ($amount <= 0) {
            throw new \DomainException('Nothing is left to send after the fees.');
        }
        $largest = (float) InstitutionSetting::getValue($loan->institution_id, self::LARGEST, 0);
        if ($largest > 0 && $amount > $largest) {
            throw new \DomainException('Your settings allow at most TZS '.number_format($largest).' in one ClickPesa payout.');
        }
    }

    /**
     * @param  array<string, ?string>  $place
     * @return array<string, mixed>
     */
    private function order(int $institutionId, float $amount, string $method, array $place, string $reference): array
    {
        $order = ['amount' => floor($amount) === $amount ? (int) $amount : round($amount, 2), 'currency' => 'TZS', 'orderReference' => $reference];
        if ($method === 'Mobile_Money') {
            return $order + ['phoneNumber' => MoneyPlaces::phone($place['payout_account'] ?? null) ?? throw new \DomainException('This is not a Tanzanian mobile number.')];
        }

        return $order + ['accountNumber' => MoneyPlaces::account('Bank', $place['payout_account'] ?? null), 'accountName' => (string) ($place['payout_name'] ?? ''), 'accountCurrency' => 'TZS', 'bic' => $this->bic($institutionId, (string) ($place['payout_provider'] ?? ''))];
    }

    private function bic(int $institutionId, string $bank): string
    {
        $all = Cache::remember('gateway-banks', now()->addDay(), function () use ($institutionId): array {
            try {
                return collect($this->gateway->banks($institutionId))->mapWithKeys(fn (array $one) => [(string) MoneyPlaces::bankCalled($one['name'] ?? '') => $one['bic'] ?? null])->filter()->forget('')->all();
            } catch (ConnectionException|RequestException) {
                throw new \DomainException('ClickPesa could not say which banks it reaches. Nothing was sent.');
            }
        });

        return $all[$bank] ?? throw new \DomainException('ClickPesa does not reach '.MoneyPlaces::name('Bank', $bank).', or names it in another way. Pay it at the bank.');
    }

    /** Letters and figures only, 20 at most. */
    private function reference(Loan $loan): string
    {
        return 'P'.substr((string) preg_replace('/[^A-Z0-9]/', '', strtoupper($loan->loan_no)), -10).strtoupper(Str::random(8));
    }

    /** Two names of one person: banks turn them around, shorten them and leave the middle one out. */
    public static function isSameName(string $one, string $other): bool
    {
        $words = fn (string $name): array => array_values(array_unique(array_filter(preg_split('/[^A-Z0-9]+/', strtoupper(Str::ascii($name))), fn (string $word) => strlen($word) > 1)));
        [$one, $other] = [$words($one), $words($other)];
        $shared = count(array_intersect($one, $other));

        return $shared >= 2 || ($shared === 1 && min(count($one), count($other)) === 1);
    }

    private function words(RequestException $problem): string
    {
        $said = $problem->response->json('message');

        return mb_substr(is_array($said) ? implode(' ', array_filter($said, is_string(...))) : (string) ($said ?: 'answer '.$problem->response->status()), 0, 300);
    }
}
