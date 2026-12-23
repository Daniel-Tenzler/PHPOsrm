<?php

declare(strict_types=1);

use PhpOsrm\Request\Source;
use PhpOsrm\Request\TripRequest;

require __DIR__ . '/bootstrap.php';

$result = client()->trip(new TripRequest(berlin(), roundtrip: false, source: Source::First));
print_r(array_column($result->waypoints ?? [], 'waypoint_index'));
