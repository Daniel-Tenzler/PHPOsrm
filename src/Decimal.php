<?php

declare(strict_types=1);

namespace PhpOsrm;

/** @internal Plain decimal wire spelling for validated finite numbers. */
final class Decimal
{
    public static function format(float $value): string
    {
        if ($value == 0.0) {
            return '0';
        }
        // %h is locale independent. 17 significant digits suffice for binary64.
        $absolute = abs($value);
        for ($digits = 1; $digits <= 17; ++$digits) {
            $text = sprintf('%.*h', $digits, $absolute);
            if ((float) $text === $absolute) {
                break;
            }
        }
        $sign = $value < 0 ? '-' : '';
        if (!str_contains($text, 'e')) {
            return $sign . $text;
        }
        [$mantissa, $power] = explode('e', $text);
        $digits = rtrim(str_replace('.', '', $mantissa), '0');
        $point = 1 + (int) $power;
        if ($point <= 0) {
            return $sign . '0.' . str_repeat('0', -$point) . $digits;
        }
        if ($point >= strlen($digits)) {
            return $sign . str_pad($digits, $point, '0');
        }
        return $sign . substr_replace($digits, '.', $point, 0);
    }
}
