<?php

declare(strict_types=1);

namespace PhpOsrm\Request;

use PhpOsrm\ResponseFormat;
use PhpOsrm\Exception\ValidationException;
use PhpOsrm\ValueObject\Bearing;
use PhpOsrm\ValueObject\Coordinate;
use PhpOsrm\ValueObject\EncodedPolyline;

final readonly class NearestRequest
{
    public string $path;

    /** @var array<string, string> */
    public array $options;

    /**
     * @param list<Coordinate>|EncodedPolyline $coordinates
     * @param list<Bearing|null>|null $bearings
     * @param list<float|Radius|null>|null $radiuses
     * @param list<string|null>|null $hints
     * @param list<Approach|null>|null $approaches
     * @param list<string>|null $exclude
     */
    public function __construct(
        array|EncodedPolyline $coordinates,
        public string $profile = 'driving',
        int|null $number = null,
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
        if ($number !== null && ($number < 1 || $number > 4294967295)) {
            throw new ValidationException('Invalid nearest options.');
        }
        $query = new Query($coordinates, nearest: true);
        $this->path = $query->path;
        $this->options = $query->serialize([
            'number' => $number,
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
