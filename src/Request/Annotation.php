<?php

declare(strict_types=1);

namespace PhpOsrm\Request;

enum Annotation: string
{
    case Nodes = 'nodes';
    case Distance = 'distance';
    case Duration = 'duration';
    case Datasources = 'datasources';
    case Weight = 'weight';
    case Speed = 'speed';
}
