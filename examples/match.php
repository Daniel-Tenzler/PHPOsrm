<?php

declare(strict_types=1);

use PhpOsrm\Request\Gaps;
use PhpOsrm\Request\MatchRequest;
use PhpOsrm\ValueObject\Coordinate;

require __DIR__ . '/bootstrap.php';

$trace = [
    berlin()[0],
    Coordinate::fromLngLat(13.38875, 52.51740),
    Coordinate::fromLngLat(13.38865, 52.51775),
    Coordinate::fromLngLat(13.38855, 52.51810),
];
$result = client()->match(new MatchRequest(
    $trace,
    timestamps: [0, 5, 10, 15],
    gaps: Gaps::Ignore,
    radiuses: [20, 20, 20, 20],
));
foreach ($result->matchings as $matching) {
    printf("%.1f m matched, confidence %.3f\n", $matching->distance, $matching->confidence);
}
foreach ($result->tracepoints ?? [] as $i => $point) {
    printf("Sample %d: matching %s\n", $i, $point->matchings_index ?? 'none');
}
