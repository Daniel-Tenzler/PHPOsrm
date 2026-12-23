<?php

declare(strict_types=1);

namespace PhpOsrm\Request;

enum Snapping: string
{
    case Default = 'default';
    case Any = 'any';
}
