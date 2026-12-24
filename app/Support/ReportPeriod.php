<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** The dates a report covers, with the period of the same length just before it. */
class ReportPeriod
{
    public readonly CarbonImmutable $previousStart;

    public readonly CarbonImmutable $previousEnd;

    public function __construct(public readonly CarbonImmutable $start, public readonly CarbonImmutable $end)
    {
        $this->previousEnd = $start->subDay();
        $this->previousStart = $this->previousEnd->subDays((int) $start->diffInDays($end));
    }

    /** From the `from` and `to` of the request; when they are left out, the month (or year) so far. */
    public static function fromRequest(Request $request, string $default = 'month'): self
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $end = $request->filled('to') ? CarbonImmutable::parse($request->to) : CarbonImmutable::today();
        $start = $request->filled('from') ? CarbonImmutable::parse($request->from) : ($default === 'year' ? $end->startOfYear() : $end->startOfMonth());

        // Only `from` was given and it lies ahead of today.
        return new self($start, $end->max($start));
    }

    public function previous(): self
    {
        return new self($this->previousStart, $this->previousEnd);
    }

    /** @return array{from: string, to: string} */
    public function query(): array
    {
        return ['from' => $this->start->toDateString(), 'to' => $this->end->toDateString()];
    }

    public function label(): string
    {
        return $this->start->format('d M Y').' to '.$this->end->format('d M Y');
    }

    /** @return array<string, array{from: string, to: string}> The quick choices above a report. */
    public static function choices(): array
    {
        $today = CarbonImmutable::today();
        $lastMonth = $today->subMonthNoOverflow();

        return array_map(fn (array $dates) => (new self(...$dates))->query(), [
            'This week' => [$today->startOfWeek(CarbonImmutable::MONDAY), $today],
            'This month' => [$today->startOfMonth(), $today],
            'Last month' => [$lastMonth->startOfMonth(), $lastMonth->endOfMonth()->startOfDay()],
            'Last 30 days' => [$today->subDays(29), $today],
            'This year' => [$today->startOfYear(), $today],
        ]);
    }
}
