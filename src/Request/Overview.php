<?php

declare(strict_types=1);

namespace PhpOsrm\Request;

enum Overview: string
{
    case Simplified = 'simplified';
    case Full = 'full';
    case None = 'false';
}
