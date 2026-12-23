<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use Psr\Http\Message\ResponseInterface;

final readonly class TripResponse extends JsonResponse
{
    /** @var list<Route> */
    public array $trips;

    /** @var list<\stdClass>|null */
    public ?array $waypoints;

    public function __construct(ResponseInterface $response)
    {
        parent::__construct($response);
        $this->trips = $this->routesFrom('trips');
        $this->waypoints = $this->objects('waypoints');
    }
}
