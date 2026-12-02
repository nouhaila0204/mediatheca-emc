<?php

declare(strict_types=1);

namespace App\Service\Import;

final class Isbn
{
    public static function normalize(string $input): ?string
    {
        if (strlen($input) > 120) {
            return null;
        }
        $value = strtoupper(preg_replace('/[\p{Z}\s\p{Pd}]+/u', '', $input) ?? '');
        if (preg_match('/^\d{9}[0-9X]$/D', $value)) {
            $sum = 0;
            for ($i = 0; $i < 10; ++$i) {
                $sum += ($value[$i] === 'X' ? 10 : (int) $value[$i]) * (10 - $i);
            }
            $prefix = '978'.substr($value, 0, 9);

            return $sum % 11 === 0 ? $prefix.self::checkDigit($prefix) : null;
        }

        return preg_match('/^97[89]\d{10}$/D', $value) && $value[12] === self::checkDigit(substr($value, 0, 12)) ? $value : null;
    }

    private static function checkDigit(string $prefix): string
    {
        $sum = 0;
        for ($i = 0; $i < 12; ++$i) {
            $sum += (int) $prefix[$i] * ($i % 2 === 0 ? 1 : 3);
        }

        return (string) ((10 - $sum % 10) % 10);
    }
}
