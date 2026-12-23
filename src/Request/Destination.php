<?php

declare(strict_types=1);

namespace PhpOsrm\Request;

enum Destination: string
{
    case Any = 'any';
    case Last = 'last';
}
