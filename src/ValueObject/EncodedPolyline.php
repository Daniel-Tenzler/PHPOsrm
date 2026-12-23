<?php

declare(strict_types=1);

namespace PhpOsrm\ValueObject;

use PhpOsrm\Exception\ValidationException;

final readonly class EncodedPolyline implements \Stringable
{
    public int $count;

    public function __construct(public string $encoded, public int $precision = 5)
    {
        if (!in_array($precision, [5, 6], true) || $encoded === '') {
            throw new ValidationException('Expected a non-empty polyline with precision 5 or 6.');
        }

        // Check the delta stream without re-encoding it or trusting a caller-supplied count.
        $position = [0, 0];
        $component = $shift = $value = 0;
        $scale = 10 ** $precision;
        for ($i = 0; $i < strlen($encoded); ++$i) {
            $chunk = ord($encoded[$i]) - 63;
            if ($chunk < 0 || $chunk > 63 || $shift > 25) {
                throw new ValidationException('Invalid polyline component.');
            }
            $value |= ($chunk & 31) << $shift;
            if ($chunk >= 32) {
                $shift += 5;
                continue;
            }
            $axis = $component++ % 2;
            $position[$axis] += ($value >> 1) ^ -($value & 1);
            if (abs($position[$axis]) > ($axis === 0 ? 90 : 180) * $scale) {
                throw new ValidationException('Polyline coordinate out of range.');
            }
            $shift = $value = 0;
        }
        if ($shift !== 0 || $component % 2 !== 0) {
            throw new ValidationException('Incomplete polyline.');
        }
        $this->count = intdiv($component, 2);
    }

    public function __toString(): string
    {
        return ($this->precision === 5 ? 'polyline' : 'polyline6') . "($this->encoded)";
    }
}
