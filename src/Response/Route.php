<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

final readonly class Route
{
    public function __construct(public float $distance, public float $duration, public \stdClass $data)
    {
    }
}
