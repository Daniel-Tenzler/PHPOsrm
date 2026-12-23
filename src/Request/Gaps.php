<?php

declare(strict_types=1);

namespace PhpOsrm\Request;

enum Gaps: string
{
    case Split = 'split';
    case Ignore = 'ignore';
}
