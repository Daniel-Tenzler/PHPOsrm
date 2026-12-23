<?php

declare(strict_types=1);

use PhpOsrm\Request\NearestRequest;

require __DIR__ . '/bootstrap.php';

$result = client()->nearest(new NearestRequest([berlin()[0]], number: 2));
foreach ($result->waypoints ?? [] as $point) {
    printf("%s: %.2f m away\n", $point->name ?? 'Unnamed', $point->distance);
}
