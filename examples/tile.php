<?php

declare(strict_types=1);

use PhpOsrm\Request\TileRequest;

require __DIR__ . '/bootstrap.php';

$osrm = client();
$tile = $osrm->tile(new TileRequest(x: 4400, y: 2686, z: 13));
$raw = $osrm->request('tile', 'driving', 'tile(4400,2686,13).mvt');
if ($raw->getStatusCode() !== 200 || $tile->body !== (string) $raw->getBody()) {
    throw new RuntimeException('Tile responses differ.');
}
printf("%d bytes, identical to raw response\n", strlen($tile->body));
