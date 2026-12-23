<?php

declare(strict_types=1);

namespace PhpOsrm\Request;

enum Approach: string
{
    case Curb = 'curb';
    case Opposite = 'opposite';
    case Unrestricted = 'unrestricted';
}
