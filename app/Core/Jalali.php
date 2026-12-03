<?php
namespace Dayakesht\Core;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * تبدیل متمرکز تاریخ جلالی و میلادی بر پایه الگوریتم jdf.
 * تاریخ در دیتابیس همیشه میلادی و در رابط کاربری شمسی است.
 */
final class Jalali
{
    private const J_DAYS = [31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29];
    private const G_DAYS = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    private const MONTHS = ['', 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];

    public static function toJalali(int $gy, int $gm, int $gd): array
    {
        $gy -= 1600;
        $gm -= 1;
        $gd -= 1;
        $gDayNo = 365 * $gy + self::div($gy + 3, 4) - self::div($gy + 99, 100) + self::div($gy + 399, 400);
        for ($i = 0; $i < $gm; $i++) {
            $gDayNo += self::G_DAYS[$i];
        }
        if ($gm > 1 && (($gy % 4 === 0 && $gy % 100 !== 0) || ($gy % 400 === 0))) {
            $gDayNo++;
        }
        $gDayNo += $gd;
        $jDayNo = $gDayNo - 79;
        $jNp = self::div($jDayNo, 12053);
        $jDayNo = self::mod($jDayNo, 12053);
        $jy = 979 + 33 * $jNp + 4 * self::div($jDayNo, 1461);
        $jDayNo = self::mod($jDayNo, 1461);
        if ($jDayNo >= 366) {
            $jy += self::div($jDayNo - 1, 365);
            $jDayNo = self::mod($jDayNo - 1, 365);
        }
        for ($i = 0; $i < 11 && $jDayNo >= self::J_DAYS[$i]; $i++) {
            $jDayNo -= self::J_DAYS[$i];
        }
        return [$jy, $i + 1, $jDayNo + 1];
    }

    public static function toGregorian(int $jy, int $jm, int $jd): array
    {
        if (!self::isValid($jy, $jm, $jd)) {
            throw new InvalidArgumentException('تاریخ شمسی معتبر نیست.');
        }
        return self::toGregorianUnchecked($jy, $jm, $jd);
    }

    public static function isValid(int $jy, int $jm, int $jd): bool
    {
        if ($jy < 1 || $jm < 1 || $jm > 12 || $jd < 1) {
            return false;
        }
        $max = $jm <= 6 ? 31 : ($jm <= 11 ? 30 : (self::isLeap($jy) ? 30 : 29));
        return $jd <= $max;
    }

    public static function isLeap(int $jy): bool
    {
        [$gy1, $gm1, $gd1] = self::toGregorianUnchecked($jy, 1, 1);
        [$gy2, $gm2, $gd2] = self::toGregorianUnchecked($jy + 1, 1, 1);
        $start = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $gy1, $gm1, $gd1));
        $end = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $gy2, $gm2, $gd2));
        return (int) $start->diff($end)->format('%a') === 366;
    }

    public static function format(DateTimeImmutable $date, bool $withTime = false): string
    {
        [$jy, $jm, $jd] = self::toJalali((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));
        $result = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
        return $withTime ? $result . ' ' . $date->format('H:i') : $result;
    }

    public static function parse(string $value, ?string $time = null): ?string
    {
        $value = en_number($value);
        $value = str_replace(['-', '.'], '/', trim($value));
        if (!preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $value, $m)) {
            return null;
        }
        try {
            [$gy, $gm, $gd] = self::toGregorian((int) $m[1], (int) $m[2], (int) $m[3]);
            $time = $time ?: '00:00';
            if (!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', en_number($time), $tm)) {
                return null;
            }
            $hour = (int) $tm[1];
            $minute = (int) $tm[2];
            $second = (int) ($tm[3] ?? 0);
            if ($hour > 23 || $minute > 59 || $second > 59) {
                return null;
            }
            return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $gy, $gm, $gd, $hour, $minute, $second);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public static function today(): string
    {
        return self::format(new DateTimeImmutable('now', new DateTimeZone('Asia/Tehran')));
    }

    public static function monthName(int $month): string
    {
        return self::MONTHS[$month] ?? '';
    }

    private static function toGregorianUnchecked(int $jy, int $jm, int $jd): array
    {
        $jy -= 979;
        $jm -= 1;
        $jd -= 1;
        $jDayNo = 365 * $jy + self::div($jy, 33) * 8 + self::div(self::mod($jy, 33) + 3, 4);
        for ($i = 0; $i < $jm; $i++) {
            $jDayNo += self::J_DAYS[$i];
        }
        $jDayNo += $jd;
        $gDayNo = $jDayNo + 79;
        $gy = 1600 + 400 * self::div($gDayNo, 146097);
        $gDayNo = self::mod($gDayNo, 146097);
        $leap = true;
        if ($gDayNo >= 36525) {
            $gDayNo--;
            $gy += 100 * self::div($gDayNo, 36524);
            $gDayNo = self::mod($gDayNo, 36524);
            if ($gDayNo >= 365) {
                $gDayNo++;
            } else {
                $leap = false;
            }
        }
        $gy += 4 * self::div($gDayNo, 1461);
        $gDayNo = self::mod($gDayNo, 1461);
        if ($gDayNo >= 366) {
            $leap = false;
            $gDayNo--;
            $gy += self::div($gDayNo, 365);
            $gDayNo = self::mod($gDayNo, 365);
        }
        $gDays = self::G_DAYS;
        $gDays[1] = $leap ? 29 : 28;
        for ($gm = 0; $gm < 11 && $gDayNo >= $gDays[$gm]; $gm++) {
            $gDayNo -= $gDays[$gm];
        }
        return [$gy, $gm + 1, $gDayNo + 1];
    }

    private static function div(int $a, int $b): int
    {
        return intdiv($a, $b);
    }

    private static function mod(int $a, int $b): int
    {
        $result = $a % $b;
        return $result < 0 ? $result + $b : $result;
    }
}
