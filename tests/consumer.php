<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PhpOsrm\ClientFactory;
use PhpOsrm\Exception\ConfigurationException;
use PhpOsrm\Request\NearestRequest;
use PhpOsrm\ResponseFormat;
use PhpOsrm\ValueObject\Coordinate;

// Run in a separate process with only the consumer's autoloader.
$dir = sys_get_temp_dir() . '/phposrm-consumer-' . bin2hex(random_bytes(6));
mkdir($dir, 0700);
try {
    $package = 'daniel-tenzler/php-osrm';
    $repository = [
        'type' => 'path',
        'url' => dirname(__DIR__),
        'options' => ['symlink' => false, 'versions' => [$package => '1.0.0']],
    ];
    file_put_contents("$dir/composer.json", json_encode([
        'repositories' => [$repository],
        'require' => [$package => '1.0.0'],
    ], JSON_THROW_ON_ERROR));
    passthru('composer install --no-dev --no-interaction --no-plugins --no-scripts -d ' . escapeshellarg($dir), $exit);
    if ($exit !== 0) {
        throw new RuntimeException('Consumer install failed.');
    }
    require "$dir/vendor/autoload.php";
    if (class_exists(Google\FlatBuffers\ByteBuffer::class) || class_exists(PHPUnit\Framework\TestCase::class)) {
        throw new RuntimeException('Unexpected development dependencies.');
    }
    $body = '{"code":"Ok","waypoints":[{"location":[1,2],"distance":3}]}';
    $stub = new MockHandler([new Response(200, [], $body)]);
    $client = ClientFactory::create('https://host.invalid', httpClient: new Client(['handler' => $stub]));
    $points = [Coordinate::fromLngLat(1, 2)];
    if ($client->nearest(new NearestRequest($points))->waypoints[0]->distance !== 3.0) {
        throw new RuntimeException('JSON hydration failed.');
    }
    try {
        $client->nearest(new NearestRequest($points, responseFormat: ResponseFormat::FlatBuffers));
        throw new RuntimeException('Missing runtime was not reported.');
    } catch (ConfigurationException $error) {
        if (!str_contains($error->getMessage(), 'google/flatbuffers')) {
            throw $error;
        }
    }
    echo "JSON-only consumer passed.\n";
} finally {
    $tree = new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS);
    foreach (new RecursiveIteratorIterator($tree, RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($dir);
}
