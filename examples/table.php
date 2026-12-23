<?php

declare(strict_types=1);

use PhpOsrm\Request\TableAnnotation;
use PhpOsrm\Request\TableRequest;

require __DIR__ . '/bootstrap.php';

$result = client()->table(new TableRequest(
    berlin(),
    sources: [0],
    destinations: [1, 2],
    annotations: TableAnnotation::Both,
));
print_r(['seconds' => $result->durations, 'meters' => $result->distances]);
