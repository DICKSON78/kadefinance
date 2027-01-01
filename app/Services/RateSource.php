<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ExchangeRate;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Brings the rates of the day in by itself, for the currencies an institution uses. Nothing about the institution is sent.
 * The open one is fawazahmed0/exchange-api (CC0, no limit); the other is the table the Bank of Tanzania publishes.
 */
class RateSource
{
    public const SETTING = 'rate_source';

    public const FOLLOWED = 'rate_currencies';

    public const OFF = 'off';

    public const OPEN = 'open';

    public const BOT = 'bot';

    public const NAMES = [self::OPEN => 'Open source, every day', self::BOT => 'Bank of Tanzania, every working day', self::OFF => 'We write them ourselves'];

    /** Tried in turn, as its makers ask. */
    private const OPEN_ADDRESSES = ['https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/tzs.min.json', 'https://latest.currency-api.pages.dev/v1/currencies/tzs.min.json'];

    private const BOT_ADDRESS = 'https://www.bot.go.tz/ExchangeRate/excRates';

    /** Older than this, over a weekend and holidays, what a source says is no longer the rate of the day. */
    private const DAYS = 6;

    /** Minutes that an answer serves everybody, so open pages never crowd a source. */
    private const KEPT = 10;

    public function __construct(private readonly Currencies $currencies, private readonly Alerts $alerts) {}

    public static function of(int $institutionId): string
    {
        $source = InstitutionSetting::getValue($institutionId, self::SETTING, self::OPEN);

        return isset(self::NAMES[$source]) ? $source : self::OFF;
    }

    /**
     * Every currency is there from the first day; an institution may choose fewer.
     *
     * @return list<string>
     */
    public static function followed(int $institutionId): array
    {
        $all = array_keys(Currencies::names());
        $chosen = InstitutionSetting::getValue($institutionId, self::FOLLOWED);

        return $chosen === null ? $all : array_values(array_intersect($all, explode(',', (string) $chosen)));
    }

    /** A new institution has the rates as soon as it looks for them: those read last for everybody, without asking the source. */
    public function ready(int $institutionId): void
    {
        $said = cache()->get('rates-last-'.self::of($institutionId));
        if (! $said || ExchangeRate::withoutGlobalScopes()->where('institution_id', $institutionId)->exists()) {
            return;
        }
        foreach (array_intersect_key($said['rates'], array_flip(self::followed($institutionId))) as $currency => $rate) {
            rescue(fn () => AuditLog::bySystem(fn () => $this->currencies->record($institutionId, $currency, $rate, today(), null, source: $this->label(self::of($institutionId), $said['on']))));
        }
    }

    /** @param  list<string>  $currencies */
    public function choose(Institution $institution, string $source, array $currencies): void
    {
        InstitutionSetting::setValue($institution->id, self::SETTING, $source);
        InstitutionSetting::setValue($institution->id, self::FOLLOWED, implode(',', $currencies));
        AuditLog::record('UPDATE', $institution, null, 'Exchange rates: '.self::NAMES[$source].($currencies ? ', '.implode(', ', $currencies) : ''));
    }

    /** For every institution at work. One that fails does not stop the others. */
    public function updateAll(): void
    {
        // Kept for whoever registers next.
        rescue(fn () => $this->ask(self::OPEN), report: false);
        foreach (Institution::withoutGlobalScopes()->where('is_active', true)->pluck('id') as $id) {
            if (self::of((int) $id) === self::OFF) {
                continue;
            }
            try {
                Tenant::runAs((int) $id, fn () => $this->update((int) $id));
            } catch (\Throwable $e) {
                Log::warning('Exchange rates of an institution were not brought in.', ['institution_id' => $id, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * While somebody has the page of currencies open. The source is asked every few minutes, however many are looking.
     * False when the last try brought nothing.
     */
    public function look(int $institutionId): bool
    {
        if (cache()->add('rates-looked-'.$institutionId, true, now()->addMinutes(self::KEPT))) {
            $result = AuditLog::bySystem(fn (): array => $this->update($institutionId));
            cache()->put('rates-failed-'.$institutionId, $result['problems'] !== [], now()->addDay());
        }

        return ! cache()->get('rates-failed-'.$institutionId, false);
    }

    /** Changes when any rate of the institution does. */
    public static function stamp(int $institutionId): string
    {
        $rates = ExchangeRate::withoutGlobalScopes()->where('institution_id', $institutionId);

        return md5($rates->count().'|'.$rates->max('updated_at').'|'.$rates->orderByDesc('starts_on')->orderByDesc('id')->limit(40)->pluck('rate')->implode(','));
    }

    /**
     * A rate that a person wrote for today stays.
     *
     * @return array{done: list<string>, problems: list<string>}
     */
    public function update(int $institutionId, ?int $userId = null): array
    {
        $source = self::of($institutionId);
        $result = ['done' => [], 'problems' => []];
        if ($source === self::OFF || ! $followed = self::followed($institutionId)) {
            return $result;
        }
        try {
            $published = $this->ask($source, isFresh: $userId !== null);
        } catch (\Throwable $e) {
            Log::warning('Exchange rates could not be read.', ['source' => $source, 'error' => $e->getMessage()]);
            $result['problems'][] = 'The rates could not be read. The last ones stay until the next try.';

            return $this->tell($institutionId, $result, $userId === null);
        }
        foreach ($followed as $currency) {
            $today = ExchangeRate::withoutGlobalScopes()->where('institution_id', $institutionId)->where('currency', $currency)->whereDate('starts_on', today()->toDateString())->first();
            if ($today && (! $today->source || $today->source === $this->label($source, $published['on']))) {
                continue;
            }
            if (! $rate = $published['rates'][$currency] ?? null) {
                // Who uses the whole list is not told what one source leaves out.
                if (count($followed) === count(Currencies::names())) {
                    continue;
                }
                $result['problems'][] = $currency.' is not in the list of this source. Write it yourself.';

                continue;
            }
            try {
                $this->currencies->record($institutionId, $currency, $rate, today(), $userId, source: $this->label($source, $published['on']));
                $result['done'][] = $currency.' '.number_format($rate, 2);
            } catch (\Throwable $e) {
                // A source that is suddenly far off, or a closed month: a person decides.
                $result['problems'][] = $currency.' was not taken at '.number_format($rate, 2).'. '.($e instanceof \DomainException ? $e->getMessage() : 'Try again.');
                $e instanceof \DomainException ?: report($e);
            }
        }

        return $this->tell($institutionId, $result, $userId === null);
    }

    private function label(string $source, string $on): string
    {
        return ($source === self::BOT ? 'Bank of Tanzania' : 'Open source').' '.$on;
    }

    /**
     * Told once a day, however often it was tried.
     *
     * @param  array{done: list<string>, problems: list<string>}  $result
     * @return array{done: list<string>, problems: list<string>}
     */
    private function tell(int $institutionId, array $result, bool $isAlone): array
    {
        if ($result['problems'] && $isAlone && cache()->add('rates-told-'.$institutionId.'-'.today()->toDateString(), true, now()->addDay())) {
            $this->alerts->ratesNotRead($institutionId, implode(' ', $result['problems']));
        }

        return $result;
    }

    /**
     * What a source says today: shillings for one unit of each currency.
     *
     * @return array{on: string, rates: array<string, float>}
     */
    public function ask(string $source, bool $isFresh = false): array
    {
        $found = $isFresh ? null : cache()->get('rates-said-'.$source);
        if (! $found) {
            $found = $source === self::BOT ? $this->readBank() : $this->readOpen();
            cache()->put('rates-said-'.$source, $found, now()->addMinutes(self::KEPT));
        }
        $on = Carbon::parse($found['on']);
        if ($on->diffInDays(today(), false) > self::DAYS || $on->gt(today()->addDays(2)) || ! $found['rates']) {
            throw new \RuntimeException('The list of '.$found['on'].' is too old or empty.');
        }

        cache()->put('rates-last-'.$source, $found, now()->addDays(self::DAYS));

        return $found;
    }

    /** @return array{on: string, rates: array<string, float>} */
    private function readOpen(): array
    {
        foreach (self::OPEN_ADDRESSES as $address) {
            try {
                $said = $this->get($address)->json();
            } catch (\Throwable $e) {
                $last = $e;

                continue;
            }
            $rates = [];
            foreach (array_keys(Currencies::names()) as $currency) {
                $one = $said['tzs'][strtolower($currency)] ?? null;
                if (is_numeric($one) && $one > 0) {
                    $rates[$currency] = round(1 / $one, 6);
                }
            }
            if ($rates && is_string($said['date'] ?? null)) {
                return ['on' => $said['date'], 'rates' => $rates];
            }
        }
        throw new \RuntimeException('Neither address answered.', previous: $last ?? null);
    }

    /** The mean of buying and selling. @return array{on: string, rates: array<string, float>} */
    private function readBank(): array
    {
        $page = $this->get(self::BOT_ADDRESS)->body();
        $rates = [];
        $on = null;
        preg_match_all('/<tr[^>]*>(.*?)<\/tr>/s', $page, $rows);
        foreach ($rows[1] as $row) {
            preg_match_all('/<td[^>]*>(.*?)<\/td>/s', $row, $cells);
            $cells = array_map(fn (string $cell): string => trim(html_entity_decode(strip_tags($cell))), $cells[1]);
            // They still call the kwacha of Zambia by its old code.
            $currency = ($cells[1] ?? '') === 'ZMK' ? 'ZMW' : ($cells[1] ?? '');
            if (count($cells) < 6 || ! isset(Currencies::names()[$currency])) {
                continue;
            }
            [$buying, $selling, $mean] = array_map(fn (string $figure): float => (float) str_replace(',', '', $figure), array_slice($cells, 2, 3));
            // A table whose columns were moved is not believed.
            if ($mean > 0 && $mean >= $buying * 0.999 && $mean <= $selling * 1.001 && $day = \DateTimeImmutable::createFromFormat('!d-M-y', $cells[5])) {
                $rates[$currency] = $mean;
                $on = max($on, $day->format('Y-m-d'));
            }
        }

        return ['on' => $on ?? throw new \RuntimeException('The table of the bank could not be read.'), 'rates' => $rates];
    }

    private function get(string $address): Response
    {
        return Http::withUserAgent('exchange-client/1.0')->withoutRedirecting()->connectTimeout(8)->timeout(20)->get($address)->throwUnlessStatus(200);
    }
}
