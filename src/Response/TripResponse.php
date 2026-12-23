<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use PhpOsrm\ResponseFormat;
use Psr\Http\Message\ResponseInterface;

final readonly class TripResponse extends JsonResponse
{
    /** @var list<Route> */
    public array $trips;

    /** @var list<\stdClass>|null */
    public ?array $waypoints;

    public function __construct(ResponseInterface $response, ResponseFormat $format = ResponseFormat::Json)
    {
        parent::__construct($response, $format, 'trip');
        $this->trips = $this->routesFrom('trips');
        $this->waypoints = $this->objects('waypoints');
    }
}
