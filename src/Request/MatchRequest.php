<?php

declare(strict_types=1);

namespace PhpOsrm\Request;

use PhpOsrm\ResponseFormat;
use PhpOsrm\Exception\ValidationException;
use PhpOsrm\ValueObject\Bearing;
use PhpOsrm\ValueObject\Coordinate;
use PhpOsrm\ValueObject\EncodedPolyline;

final readonly class MatchRequest
{
    public string $path;
    public int $coordinateCount;

    /** @var array<string, string> */
    public array $options;

    /**
     * @param list<Coordinate>|EncodedPolyline $coordinates
     * @param bool|list<Annotation>|null $annotations
     * @param list<int>|null $timestamps
     * @param list<int>|null $waypoints
     * @param list<Bearing|null>|null $bearings
     * @param list<float|Radius|null>|null $radiuses
     * @param list<string|null>|null $hints
     * @param list<Approach|null>|null $approaches
     * @param list<string>|null $exclude
     */
    public function __construct(
        array|EncodedPolyline $coordinates,
        public string $profile = 'driving',
        bool|null $steps = null,
        Geometry|null $geometries = null,
        Overview|null $overview = null,
        bool|array|null $annotations = null,
        array|null $timestamps = null,
        Gaps|null $gaps = null,
        bool|null $tidy = null,
        array|null $waypoints = null,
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
        if ($radiuses !== null && in_array(Radius::Unlimited, $radiuses, true)) {
            throw new ValidationException('Invalid match options.');
        }
        $query = new Query($coordinates);
        $this->path = $query->path;
        $this->coordinateCount = $query->count;
        $this->options = $query->serialize([
            'steps' => $steps,
            'geometries' => $geometries,
            'overview' => $overview,
            'annotations' => $annotations,
            'timestamps' => $timestamps,
            'gaps' => $gaps,
            'tidy' => $tidy,
            'waypoints' => $waypoints,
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
