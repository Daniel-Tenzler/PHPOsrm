<?php

declare(strict_types=1);

namespace PhpOsrm\Request;

enum TableAnnotation: string
{
    case Duration = 'duration';
    case Distance = 'distance';
    case Both = 'duration,distance';
}
