<?php

namespace App\Services;

final class Money
{
    public static function rateNanosPerToken(string $rate): int
    {
        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $rate, $m)) {
            throw new \InvalidArgumentException('Pixelforge returned an unsupported rate.');
        }
        $cents = ((int) $m[1] * 100) + (int) str_pad($m[2] ?? '', 2, '0');

        return $cents * 10;
    }

    public static function formatNanos(int $nanos): string
    {
        return self::formatScaled($nanos, 9);
    }

    public static function formatPicos(int $picos): string
    {
        return self::formatScaled($picos, 11);
    }

    private static function formatScaled(int $amount, int $scale): string
    {
        $whole = intdiv($amount, 10 ** $scale);
        $fraction = str_pad((string) ($amount % (10 ** $scale)), $scale, '0', STR_PAD_LEFT);

        return $whole . '.' . $fraction;
    }

    public static function providerNanos(array $usage, array $rates): int
    {
        $total = 0;
        foreach (['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'] as $kind) {
            $total += ((int) ($usage[$kind] ?? 0)) * self::rateNanosPerToken((string) ($rates[$kind] ?? '0'));
        }

        return $total;
    }
}
