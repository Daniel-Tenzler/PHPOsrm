<?php

declare(strict_types=1);

namespace PhpOsrm\Request;

enum Source: string
{
    case Any = 'any';
    case First = 'first';
}
