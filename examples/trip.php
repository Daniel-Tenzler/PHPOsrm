<?php

declare(strict_types=1);

use PhpOsrm\Request\Source;
use PhpOsrm\Request\TripRequest;

require __DIR__ . '/bootstrap.php';

$result = client()->trip(new TripRequest(berlin(), roundtrip: false, source: Source::First));
foreach ($result->waypoints ?? [] as $input => $point) {
    printf("Input %d: trip %d, stop %d\n", $input, $point->trips_index, $point->waypoint_index);
}
