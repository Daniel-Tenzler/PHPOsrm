<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use PhpOsrm\ResponseFormat;
use Psr\Http\Message\ResponseInterface;

final readonly class RouteResponse extends JsonResponse
{
    /** @var non-empty-list<Route> */
    public array $routes;

    /** @var list<Waypoint>|null */
    public ?array $waypoints;

    public function __construct(ResponseInterface $response, ResponseFormat $format = ResponseFormat::Json)
    {
        parent::__construct($response, $format, 'route');
        $this->routes = $this->routesFrom('routes', Route::class);
        $this->waypoints = $this->objects('waypoints');
    }
}
