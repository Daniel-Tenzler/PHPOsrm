<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use PhpOsrm\ResponseFormat;
use Psr\Http\Message\ResponseInterface;

final readonly class TripResponse extends JsonResponse
{
    /** @var non-empty-list<Trip> */
    public array $trips;

    /** @var list<TripWaypoint>|null */
    public ?array $waypoints;

    public function __construct(ResponseInterface $response, ResponseFormat $format = ResponseFormat::Json)
    {
        parent::__construct($response, $format, 'trip');
        $this->trips = $this->routesFrom('trips', Trip::class);
        $this->waypoints = $this->root->optional('waypoints')?->map(static fn(Field $v) => new TripWaypoint($v));
    }
}
