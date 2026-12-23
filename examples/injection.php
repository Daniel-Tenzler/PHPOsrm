<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use PhpOsrm\ClientFactory;
use PhpOsrm\Contract\ClientInterface;
use PhpOsrm\Request\RouteRequest;
use PhpOsrm\ValueObject\Coordinate;

require __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

$deliverySeconds = static function (ClientInterface $router, Coordinate $from, Coordinate $to): float {
    return $router->route(new RouteRequest([$from, $to]))->routes[0]->duration;
};

$router = ClientFactory::create(
    baseUrl: getenv('OSRM_BASE_URL') ?: 'http://localhost:5000',
    apiKey: getenv('OSRM_API_KEY') ?: null,
    httpClient: new Client(['connect_timeout' => 2, 'timeout' => 10]),
);
[$from, $to] = berlin();
printf("%.1f seconds\n", $deliverySeconds($router, $from, $to));
