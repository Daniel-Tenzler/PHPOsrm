<?php

declare(strict_types=1);

namespace PhpOsrm\Request;

enum FallbackCoordinate: string
{
    case Input = 'input';
    case Snapped = 'snapped';
}
