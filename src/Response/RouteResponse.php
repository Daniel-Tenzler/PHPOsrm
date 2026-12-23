<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use PhpOsrm\ResponseFormat;
use Psr\Http\Message\ResponseInterface;

final readonly class RouteResponse extends JsonResponse
{
    /** @var list<Route> */
    public array $routes;

    /** @var list<\stdClass>|null */
    public ?array $waypoints;

    public function __construct(ResponseInterface $response, ResponseFormat $format = ResponseFormat::Json)
    {
        parent::__construct($response, $format, 'route');
        $this->routes = $this->routesFrom('routes');
        $this->waypoints = $this->objects('waypoints');
    }
}
