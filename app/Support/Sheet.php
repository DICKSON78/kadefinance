<?php

namespace App\Support;

/** A financial statement as rows, so that the screen, the PDF and the Excel file always show the same figures. */
class Sheet
{
    /** @var list<array{kind: string, label: string, code: ?string, values: list<float|null>, account: ?int}> */
    public array $rows = [];

    /**
     * @param  list<string>  $columns  Headings of the figures.
     * @param  array<string, string|null>  $meta
     */
    public function __construct(public readonly string $title, public readonly string $period, public readonly array $columns, public readonly array $meta = [], public ?string $note = null, public readonly bool $hasCodes = false) {}

    /** @param  list<float|null>  $values */
    public function line(string $label, array $values, ?int $account = null, ?string $code = null): self
    {
        return $this->add('line', $label, $values, $account, $code);
    }

    public function section(string $label): self
    {
        return $this->add('section', $label, []);
    }

    /** @param  list<float|null>  $values */
    public function total(string $label, array $values): self
    {
        return $this->add('total', $label, $values);
    }

    /** @param  list<float|null>  $values */
    public function grand(string $label, array $values): self
    {
        return $this->add('grand', $label, $values);
    }

    /** Accountants write a figure below zero in brackets. */
    public static function figure(?float $amount): string
    {
        return match (true) {
            $amount === null => '',
            round($amount, 2) == 0 => '–',
            $amount < 0 => '('.number_format(abs($amount), 2).')',
            default => number_format($amount, 2),
        };
    }

    public function fileName(): string
    {
        return preg_replace('/[^\w\-]+/', '_', $this->title.' '.$this->period);
    }

    /** @param  list<float|null>  $values */
    private function add(string $kind, string $label, array $values, ?int $account = null, ?string $code = null): self
    {
        $this->rows[] = ['kind' => $kind, 'label' => $label, 'code' => $code, 'values' => array_map(fn ($value) => $value === null ? null : round((float) $value, 2), $values), 'account' => $account];

        return $this;
    }
}
