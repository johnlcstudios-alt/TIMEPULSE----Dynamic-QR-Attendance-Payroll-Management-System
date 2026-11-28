<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Decimal-safe money arithmetic built on BCMath.
 * All monetary values are handled as numeric strings; never floats.
 */
final class Money
{
    public const SCALE = 2;

    public static function of(mixed $value): string
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        if ($value === null || $value === '' || !is_numeric($value)) {
            return '0.00';
        }
        return self::round((string)$value, self::SCALE);
    }

    public static function round(string $amount, int $scale = self::SCALE): string
    {
        // BCMath truncates beyond scale; add half a unit at the target scale
        // first to obtain half-up rounding (money amounts here are positive
        // or handled sign-consistently by truncation toward zero).
        $epsilon = $scale === 0 ? '0.5' : '0.' . str_repeat('0', $scale) . '5';
        $negative = bccomp($amount, '0', 8) < 0;
        $working = $negative ? bcsub('0', $amount, 8) : $amount;
        $working = bcadd($working, $epsilon, 8 + $scale);
        $rounded = bcadd($working, '0', $scale);
        return $negative ? bcsub('0', $rounded, $scale) : $rounded;
    }

    public static function add(string ...$amounts): string
    {
        $sum = '0';
        foreach ($amounts as $amount) {
            $sum = bcadd($sum, $amount, self::SCALE);
        }
        return self::round($sum);
    }

    public static function sub(string $a, string $b): string
    {
        return self::round(bcsub($a, $b, self::SCALE));
    }

    public static function mul(string $amount, string $multiplier, int $scale = 4): string
    {
        return bcmul($amount, $multiplier, $scale);
    }

    public static function div(string $amount, string $divisor, int $scale = 4): string
    {
        if (bccomp($divisor, '0', 8) === 0) {
            return '0.00';
        }
        return bcdiv($amount, $divisor, $scale);
    }

    /** Multiply then round to money scale. */
    public static function mulMoney(string $amount, string $multiplier): string
    {
        return self::round(bcmul($amount, $multiplier, 6), self::SCALE);
    }

    public static function compare(string $a, string $b): int
    {
        return bccomp(self::round($a), self::round($b), self::SCALE);
    }

    public static function greaterThan(string $a, string $b): bool
    {
        return self::compare($a, $b) > 0;
    }

    public static function lessThan(string $a, string $b): bool
    {
        return self::compare($a, $b) < 0;
    }

    public static function isZero(string $a): bool
    {
        return self::compare($a, '0.00') === 0;
    }

    public static function max(string $a, string $b): string
    {
        return self::compare($a, $b) >= 0 ? $a : $b;
    }

    public static function min(string $a, string $b): string
    {
        return self::compare($a, $b) <= 0 ? $a : $b;
    }

    /** Sum an array of numeric-string amounts. */
    public static function sum(array $amounts): string
    {
        return self::add(...array_values($amounts));
    }
}
