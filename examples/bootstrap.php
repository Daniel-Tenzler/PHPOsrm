<?php

declare(strict_types=1);

use PhpOsrm\ClientFactory;
use PhpOsrm\Contract\ClientInterface;
use PhpOsrm\ValueObject\Coordinate;

function client(): ClientInterface
{
    require_once dirname(__DIR__) . '/vendor/autoload.php';

    return ClientFactory::create(getenv('OSRM_BASE_URL') ?: 'http://localhost:5000');
}

/** @return non-empty-list<Coordinate> */
function berlin(): array
{
    require_once dirname(__DIR__) . '/vendor/autoload.php';

    return [
        Coordinate::fromLatLng(52.517037, 13.388860),
        Coordinate::fromLatLng(52.529407, 13.397634),
        Coordinate::fromLatLng(52.523219, 13.428555),
    ];
}
