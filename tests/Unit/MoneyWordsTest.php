<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyWordsTest extends TestCase
{
    /** @return list<array{0: float, 1: string}> */
    public static function amounts(): array
    {
        return [
            [0, 'Zero shillings only'],
            [15, 'Fifteen shillings only'],
            [1000, 'One thousand shillings only'],
            [3000000, 'Three million shillings only'],
            [129060, 'One hundred and twenty-nine thousand and sixty shillings only'],
            [1000000000, 'One billion shillings only'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_an_amount_is_written_in_words(float $amount, string $words): void
    {
        $this->assertSame($words, Money::words($amount));
    }
}
