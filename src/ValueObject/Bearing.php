<?php

declare(strict_types=1);

namespace PhpOsrm\ValueObject;

use PhpOsrm\Exception\ValidationException;

final readonly class Bearing implements \Stringable
{
    public function __construct(public int $value, public int $range)
    {
        if ($value < 0 || $value > 360 || $range < 0 || $range > 180) {
            throw new ValidationException('Invalid bearing or range.');
        }
    }

    public function __toString(): string
    {
        return "$this->value,$this->range";
    }
}
