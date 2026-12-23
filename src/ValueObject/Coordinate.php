<?php

declare(strict_types=1);

namespace PhpOsrm\ValueObject;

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
        return json_encode($this->longitude, JSON_THROW_ON_ERROR) . ','
            . json_encode($this->latitude, JSON_THROW_ON_ERROR);
    }
}
