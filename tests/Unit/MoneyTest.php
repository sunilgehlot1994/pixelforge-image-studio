<?php

namespace Tests\Unit;

use App\Services\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function test_it_converts_decimal_dollar_rates_to_integer_nanos(): void
    {
        self::assertSame(0, Money::rateNanosPerToken('0'));
        self::assertSame(10, Money::rateNanosPerToken('0.01'));
        self::assertSame(12340, Money::rateNanosPerToken('12.34'));
    }

    public function test_it_rejects_rates_with_more_than_two_decimal_places(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::rateNanosPerToken('0.001');
    }

    #[DataProvider('amountCases')]
    public function test_it_formats_integer_costs_without_floating_point_rounding(int $amount, int $scale, string $expected): void
    {
        $formatted = $scale === 9 ? Money::formatNanos($amount) : Money::formatPicos($amount);

        self::assertSame($expected, $formatted);
    }

    /** @return iterable<string, array{int, int, string}> */
    public static function amountCases(): iterable
    {
        yield 'one nanodollar' => [1, 9, '0.000000001'];
        yield 'one dollar' => [1_000_000_000, 9, '1.000000000'];
        yield 'one picodollar' => [1, 11, '0.00000000001'];
        yield 'sub-cent user charge' => [125_000_000_000, 11, '1.25000000000'];
    }

    public function test_it_sums_provider_costs_as_integer_nanos(): void
    {
        $cost = Money::providerNanos(
            [
                'input_text_tokens' => 2,
                'input_image_tokens' => 1,
                'output_tokens' => 3,
                'reasoning_tokens' => 4,
            ],
            [
                'input_text_tokens' => '0.01',
                'input_image_tokens' => '0.02',
                'output_tokens' => '0.03',
                'reasoning_tokens' => '0.04',
            ],
        );

        self::assertSame(290, $cost);
    }
}
