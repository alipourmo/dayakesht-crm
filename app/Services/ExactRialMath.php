<?php
namespace Dayakesht\Services;

use InvalidArgumentException;
use OverflowException;

/**
 * Exact arithmetic primitives with explicit rounding and bounded 64-bit output.
 * Quantity and proportion methods are non-negative; signed conversion is separate.
 */
final class ExactRialMath
{
    public static function quantityTimesRials(string $quantity, int $rials, string $rounding): int
    {
        if ($rials < 0 || !preg_match('/\A([0-9]{1,14})(?:\.([0-9]{1,4}))?\z/D', $quantity, $parts)) throw new InvalidArgumentException('مقدار یا مبلغ معتبر نیست.');
        $fraction = $parts[2] ?? '';
        $scaled = self::normalize($parts[1] . $fraction);
        $denominator = '1' . str_repeat('0', strlen($fraction));
        return self::roundedRatio(self::multiply($scaled, (string) $rials), $denominator, $rounding);
    }

    /** Sum unrounded quantity × rial products, then round exactly once. */
    public static function sumQuantityProducts(array $items, string $rounding): int
    {
        $total = '0';
        foreach ($items as $item) {
            $quantity = $item['quantity'];
            $rials = $item['rials'];
            if (!is_string($quantity) || !is_int($rials) || $rials < 0 || !preg_match('/\A([0-9]{1,14})(?:\.([0-9]{1,4}))?\z/D', $quantity, $parts)) {
                throw new InvalidArgumentException('مقدار یا مبلغ معتبر نیست.');
            }
            $scaled = self::normalize($parts[1] . str_pad($parts[2] ?? '', 4, '0'));
            $total = self::add($total, self::multiply($scaled, (string) $rials));
        }
        return self::roundedRatio($total, '10000', $rounding);
    }

    public static function proportion(int $rials, int $numerator, int $denominator, string $rounding): int
    {
        if ($rials < 0 || $numerator < 0 || $denominator <= 0) throw new InvalidArgumentException('نسبت مالی معتبر نیست.');
        return self::roundedRatio(self::multiply((string) $rials, (string) $numerator), (string) $denominator, $rounding);
    }

    /** Validates a non-negative DECIMAL(9,4) percentage without using float. */
    public static function commissionRate(string $rate): string
    {
        if (!preg_match('/\A([0-9]{1,5})(?:\.([0-9]{1,4}))?\z/D', $rate, $parts)) {
            throw new InvalidArgumentException('نرخ پورسانت باید غیرمنفی و حداکثر پنج رقم صحیح و چهار رقم اعشار باشد.');
        }
        return self::normalize($parts[1]) . '.' . str_pad($parts[2] ?? '', 4, '0');
    }

    public static function percentOfRials(int $rials, string $rate): int
    {
        $normalized = self::commissionRate($rate);
        $scaled = (int) str_replace('.', '', $normalized);
        return self::proportion($rials, $scaled, 1000000, 'half_up');
    }

    /** Sum quantities exactly in DECIMAL(18,4) units; output is an unbounded decimal string. */
    public static function sumQuantities(array $quantities): string
    {
        $total = '0';
        foreach ($quantities as $quantity) {
            if (!is_string($quantity) || !preg_match('/\A([0-9]{1,14})(?:\.([0-9]{1,4}))?\z/D', $quantity, $parts)) {
                throw new InvalidArgumentException('مقدار معتبر نیست.');
            }
            $total = self::add($total, self::normalize($parts[1] . str_pad($parts[2] ?? '', 4, '0')));
        }
        $total = str_pad($total, 5, '0', STR_PAD_LEFT);
        return self::normalize(substr($total, 0, -4)) . '.' . substr($total, -4);
    }

    /** Exact fixed-unit or hybrid amount; both terms are rounded together once. */
    public static function commissionFixedOrHybrid(int $basis, string $rate, array $quantities, int $fixed, bool $hybrid): int
    {
        if ($basis < 0 || $fixed < 0) throw new InvalidArgumentException('مبلغ قاعده پورسانت نمی‌تواند منفی باشد.');
        $quantity = self::sumQuantities($quantities);
        $scaledQuantity = self::normalize(str_replace('.', '', $quantity));
        // A common 1,000,000 denominator preserves both rate and quantity fractions.
        $numerator = self::multiply(self::multiply($scaledQuantity, (string) $fixed), '100');
        if ($hybrid) {
            $scaledRate = self::normalize(str_replace('.', '', self::commissionRate($rate)));
            $numerator = self::add($numerator, self::multiply((string) $basis, $scaledRate));
        }
        return self::roundedRatio($numerator, '1000000', 'half_up');
    }

    /** Accepts only whole rials: at most one decimal digit in toman. */
    public static function tomanToRials(string $toman): int
    {
        if (!preg_match('/\A([0-9]{1,19})(?:\.([0-9]))?\z/D', $toman, $parts)) throw new InvalidArgumentException('مبلغ تومان معتبر نیست.');
        return self::toInt(self::normalize($parts[1] . ($parts[2] ?? '0')));
    }

    /** Exact half-away-from-zero conversion of numeric toman strings, including exponent notation. */
    public static function tomanToRialsRounded(string $toman): int
    {
        if (strlen($toman) > 256 || !preg_match('/\A([+-]?)(?:(\d+)(?:\.(\d*))?|\.(\d+))(?:[eE]([+-]?\d+))?\z/D', $toman, $parts, PREG_UNMATCHED_AS_NULL)) {
            throw new InvalidArgumentException('مبلغ تومان معتبر نیست.');
        }
        $negative = $parts[1] === '-';
        $integer = $parts[2] ?? '0';
        $fraction = $parts[3] ?? $parts[4] ?? '';
        $digits = self::normalize($integer . $fraction);
        if ($digits === '0') return 0;
        $exponentText = $parts[5] ?? '0';
        $exponentMagnitude = ltrim(ltrim($exponentText, '+-'), '0');
        // Inputs are capped, so an exponent of this magnitude is unambiguously
        // either far below half a rial or above signed BIGINT range.
        $exponent = strlen($exponentMagnitude) > 4 ? (str_starts_with($exponentText, '-') ? -10000 : 10000) : (int) $exponentText;
        $shift = 1 + $exponent - strlen($fraction);
        if ($shift >= 0) {
            if (strlen($digits) + $shift > 19) throw new OverflowException('مبلغ از محدوده پشتیبانی‌شده خارج است.');
            $absolute = self::normalize($digits . str_repeat('0', $shift));
        } else {
            $places = -$shift;
            if ($places > strlen($digits)) return 0;
            $absolute = self::roundedDigits($digits, '1' . str_repeat('0', $places), 'half_up');
        }
        return self::toSignedInt($absolute, $negative);
    }

    public static function addRials(int $left, int $right): int
    {
        if ($left < 0 || $right < 0) throw new InvalidArgumentException('مبلغ منفی مجاز نیست.');
        return self::toInt(self::add((string) $left, (string) $right));
    }

    private static function roundedRatio(string $numerator, string $denominator, string $rounding): int
    {
        return self::toInt(self::roundedDigits($numerator, $denominator, $rounding));
    }

    private static function roundedDigits(string $numerator, string $denominator, string $rounding): string
    {
        if (!in_array($rounding, ['floor', 'half_up'], true)) throw new InvalidArgumentException('روش گردکردن معتبر نیست.');
        [$quotient, $remainder] = self::divide($numerator, $denominator);
        if ($rounding === 'half_up' && self::compare(self::multiply($remainder, '2'), $denominator) >= 0) $quotient = self::add($quotient, '1');
        return $quotient;
    }

    private static function normalize(string $value): string
    {
        $value = ltrim($value, '0');
        return $value === '' ? '0' : $value;
    }

    private static function compare(string $left, string $right): int
    {
        $left = self::normalize($left); $right = self::normalize($right);
        return (strlen($left) <=> strlen($right)) ?: strcmp($left, $right);
    }

    private static function add(string $left, string $right): string
    {
        $i = strlen($left) - 1; $j = strlen($right) - 1; $carry = 0; $result = '';
        while ($i >= 0 || $j >= 0 || $carry > 0) {
            $sum = ($i >= 0 ? ord($left[$i--]) - 48 : 0) + ($j >= 0 ? ord($right[$j--]) - 48 : 0) + $carry;
            $result .= (string) ($sum % 10); $carry = intdiv($sum, 10);
        }
        return self::normalize(strrev($result));
    }

    /** Precondition: left >= right, both non-negative integer strings. */
    private static function subtract(string $left, string $right): string
    {
        $i = strlen($left) - 1; $j = strlen($right) - 1; $borrow = 0; $result = '';
        while ($i >= 0) {
            $digit = ord($left[$i--]) - 48 - $borrow - ($j >= 0 ? ord($right[$j--]) - 48 : 0);
            $borrow = $digit < 0 ? 1 : 0;
            $result .= (string) ($digit < 0 ? $digit + 10 : $digit);
        }
        return self::normalize(strrev($result));
    }

    private static function multiply(string $left, string $right): string
    {
        $left = self::normalize($left); $right = self::normalize($right);
        $a = strlen($left); $b = strlen($right); $digits = array_fill(0, $a + $b, 0);
        for ($i = $a - 1; $i >= 0; $i--) {
            for ($j = $b - 1; $j >= 0; $j--) $digits[$i + $j + 1] += (ord($left[$i]) - 48) * (ord($right[$j]) - 48);
        }
        for ($i = count($digits) - 1; $i > 0; $i--) {
            $digits[$i - 1] += intdiv($digits[$i], 10);
            $digits[$i] %= 10;
        }
        return self::normalize(implode('', $digits));
    }

    /** Long division; quotient and remainder stay decimal strings. */
    private static function divide(string $numerator, string $denominator): array
    {
        $denominator = self::normalize($denominator);
        if ($denominator === '0') throw new InvalidArgumentException('تقسیم بر صفر مجاز نیست.');
        $quotient = ''; $remainder = '0';
        for ($i = 0, $length = strlen($numerator); $i < $length; $i++) {
            $remainder = self::normalize(($remainder === '0' ? '' : $remainder) . $numerator[$i]);
            $digit = 0;
            while (self::compare($remainder, $denominator) >= 0) {
                $remainder = self::subtract($remainder, $denominator);
                $digit++;
            }
            $quotient .= (string) $digit;
        }
        return [self::normalize($quotient), $remainder];
    }

    private static function toInt(string $value): int
    {
        return self::toSignedInt($value, false);
    }

    private static function toSignedInt(string $value, bool $negative): int
    {
        if (PHP_INT_SIZE !== 8) throw new OverflowException('مبلغ از محدوده پشتیبانی‌شده خارج است.');
        $limit = $negative ? '9223372036854775808' : (string) PHP_INT_MAX;
        $comparison = self::compare($value, $limit);
        if ($comparison > 0) throw new OverflowException('مبلغ از محدوده پشتیبانی‌شده خارج است.');
        if ($negative && $comparison === 0) return PHP_INT_MIN;
        return $negative ? -(int) $value : (int) $value;
    }
}
