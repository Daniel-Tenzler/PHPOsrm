<?php

declare(strict_types=1);

use PhpOsrm\Request\NearestRequest;

require __DIR__ . '/bootstrap.php';

$result = client()->nearest(new NearestRequest([berlin()[0]], number: 2));
print_r(array_column($result->waypoints ?? [], 'distance'));
