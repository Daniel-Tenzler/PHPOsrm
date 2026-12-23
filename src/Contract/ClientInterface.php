<?php

declare(strict_types=1);

namespace PhpOsrm\Contract;

use PhpOsrm\Request\RouteRequest;
use PhpOsrm\Response\RouteResponse;
use PhpOsrm\Request\TableRequest;
use PhpOsrm\Response\TableResponse;
use PhpOsrm\Request\NearestRequest;
use PhpOsrm\Response\NearestResponse;
use PhpOsrm\Request\MatchRequest;
use PhpOsrm\Response\MatchResponse;
use PhpOsrm\Request\TripRequest;
use PhpOsrm\Response\TripResponse;
use PhpOsrm\Request\TileRequest;
use PhpOsrm\Response\TileResponse;
use Psr\Http\Message\ResponseInterface;

interface ClientInterface
{
    public function route(RouteRequest $request): RouteResponse;

    public function table(TableRequest $request): TableResponse;

    public function nearest(NearestRequest $request): NearestResponse;

    public function match(MatchRequest $request): MatchResponse;

    public function trip(TripRequest $request): TripResponse;

    public function tile(TileRequest $request): TileResponse;

    /**
     * @param array<string, string> $options Unencoded OSRM wire values.
     */
    public function request(string $service, string $profile, string $payload, array $options = []): ResponseInterface;
}
