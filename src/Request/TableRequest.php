<?php

declare(strict_types=1);

namespace PhpOsrm\Request;

use PhpOsrm\ResponseFormat;
use PhpOsrm\ValueObject\Bearing;
use PhpOsrm\ValueObject\Coordinate;
use PhpOsrm\ValueObject\EncodedPolyline;

final readonly class TableRequest
{
    public string $path;
    public int $coordinateCount;

    /** @var array<string, string> */
    public array $options;

    /**
     * @param list<Coordinate>|EncodedPolyline $coordinates
     * @param Subset|list<int>|null $sources
     * @param Subset|list<int>|null $destinations
     * @param list<Bearing|null>|null $bearings
     * @param list<float|Radius|null>|null $radiuses
     * @param list<string|null>|null $hints
     * @param list<Approach|null>|null $approaches
     * @param list<string>|null $exclude
     */
    public function __construct(
        array|EncodedPolyline $coordinates,
        public string $profile = 'driving',
        Subset|array|null $sources = null,
        Subset|array|null $destinations = null,
        TableAnnotation|null $annotations = null,
        float|null $fallbackSpeed = null,
        FallbackCoordinate|null $fallbackCoordinate = null,
        float|null $scaleFactor = null,
        array|null $bearings = null,
        array|null $radiuses = null,
        array|null $hints = null,
        array|null $approaches = null,
        bool|null $generateHints = null,
        array|null $exclude = null,
        Snapping|null $snapping = null,
        bool|null $skipWaypoints = null,
        public ?ResponseFormat $responseFormat = null,
    ) {
        $query = new Query($coordinates);
        $this->path = $query->path;
        $this->coordinateCount = $query->count;
        $this->options = $query->serialize([
            'sources' => $sources,
            'destinations' => $destinations,
            'annotations' => $annotations,
            'fallback_speed' => $fallbackSpeed,
            'fallback_coordinate' => $fallbackCoordinate,
            'scale_factor' => $scaleFactor,
            'bearings' => $bearings,
            'radiuses' => $radiuses,
            'hints' => $hints,
            'approaches' => $approaches,
            'generate_hints' => $generateHints,
            'exclude' => $exclude,
            'snapping' => $snapping,
            'skip_waypoints' => $skipWaypoints,
        ]);
    }
}
