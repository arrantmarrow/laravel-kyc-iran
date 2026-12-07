<?php
declare(strict_types=1);

namespace KycIran\Support;

final class Validators
{
    public static function digits(string $s): string
    {
        return strtr($s, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    }

    public static function nationalCode(string $input): bool
    {
        $s = trim(self::digits($input));
        if (!preg_match('/^\d{10}$/', $s) || preg_match('/^(\d)\1{9}$/', $s)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += (int) $s[$i] * (10 - $i);
        }
        $r = $sum % 11;
        return (int) $s[9] === ($r < 2 ? $r : 11 - $r);
    }

    public static function mobile(string $input): ?string
    {
        $s = preg_replace('/[\s\-()]/', '', self::digits($input));
        $s = preg_replace('/^(\+98|0098|98)/', '0', $s);
        if (preg_match('/^9\d{9}$/', $s)) {
            $s = '0' . $s;
        }
        return preg_match('/^09\d{9}$/', $s) ? $s : null;
    }

    public static function cardNumber(string $input): bool
    {
        $s = preg_replace('/[\s-]/', '', self::digits($input));
        if (!preg_match('/^\d{16}$/', $s)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 16; $i++) {
            $d = (int) $s[$i];
            if ($i % 2 === 0) {
                $d *= 2;
                $d > 9 && $d -= 9;
            }
            $sum += $d;
        }
        return $sum % 10 === 0;
    }

    /** Jalali birth date "1370/05/21" (any separator, Persian digits ok) -> normalized "1370/05/21" or null. */
    public static function jalaliDate(string $input): ?string
    {
        if (!preg_match('/^(\d{4})\D+(\d{1,2})\D+(\d{1,2})$/', trim(self::digits($input)), $m)) {
            return null;
        }
        [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        $max = $mo <= 6 ? 31 : 30;
        if ($y < 1250 || $y > 1500 || $mo < 1 || $mo > 12 || $d < 1 || $d > $max) {
            return null;
        }
        return sprintf('%04d/%02d/%02d', $y, $mo, $d);
    }

    public static function maskCard(string $card): string
    {
        $c = preg_replace('/\D/', '', self::digits($card));
        return strlen($c) === 16 ? substr($c, 0, 6) . '******' . substr($c, -4) : '****';
    }
}
