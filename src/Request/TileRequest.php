<?php

declare(strict_types=1);

namespace PhpOsrm\Request;

use PhpOsrm\Exception\ValidationException;

final readonly class TileRequest
{
    public string $path;

    public function __construct(int $x, int $y, int $z, public string $profile = 'driving')
    {
        if ($z < 12 || $z > 19 || min($x, $y) < 0 || max($x, $y) >= 1 << $z) {
            throw new ValidationException('Invalid tile coordinates or zoom.');
        }
        $this->path = "tile($x,$y,$z).mvt";
    }
}
