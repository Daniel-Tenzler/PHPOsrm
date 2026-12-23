<?php

declare(strict_types=1);

namespace PhpOsrm\ValueObject;

use PhpOsrm\Decimal;
use PhpOsrm\Exception\ValidationException;

final readonly class Coordinate implements \Stringable
{
    private function __construct(public float $longitude, public float $latitude)
    {
        if (!is_finite($longitude) || !is_finite($latitude) || abs($longitude) > 180 || abs($latitude) > 90) {
            throw new ValidationException('Invalid longitude or latitude.');
        }
    }

    public static function fromLatLng(float $latitude, float $longitude): self
    {
        return new self($longitude, $latitude);
    }

    public static function fromLngLat(float $longitude, float $latitude): self
    {
        return new self($longitude, $latitude);
    }

    public function __toString(): string
    {
        return Decimal::format($this->longitude) . ',' . Decimal::format($this->latitude);
    }
}
