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
    $archive = in_array('--archive', $argv, true);
    if ($archive) {
        $zip = "$dir/candidate.zip";
        passthru('git archive --format=zip -o ' . escapeshellarg($zip) . ' HEAD', $status);
        if ($status !== 0) {
            throw new RuntimeException('Cannot export the candidate commit.');
        }
        $metadata = json_decode((string) shell_exec('git show HEAD:composer.json'), true, flags: JSON_THROW_ON_ERROR);
        if ($metadata['name'] !== $package || isset($metadata['version'])) {
            throw new RuntimeException('Expected the release name and a tag-derived version.');
        }
        $metadata['version'] = '1.0.0';
        $metadata['dist'] = ['type' => 'zip', 'url' => $zip, 'shasum' => sha1_file($zip)];
        $repository = ['type' => 'package', 'package' => $metadata];
    }
    file_put_contents("$dir/composer.json", json_encode([
        'repositories' => [$repository],
        'require' => [$package => '1.0.0'],
    ], JSON_THROW_ON_ERROR));
    passthru('composer install --no-dev --no-interaction --no-plugins --no-scripts -d ' . escapeshellarg($dir), $exit);
    if ($exit !== 0) {
        throw new RuntimeException('Consumer install failed.');
    }
    require "$dir/vendor/autoload.php";
    if ($archive) {
        $root = "$dir/vendor/$package";
        $files = [
            'LICENSE', 'generated/LICENSE', 'schemas/LICENSE.TXT', 'schemas/fields.php', 'docs/README.md',
            'generated/osrm/engine/api/fbresult/FBResult.php', 'CHANGELOG.md', 'examples/route.php',
        ];
        foreach ($files as $required) {
            if (!is_file("$root/$required")) {
                throw new RuntimeException("Missing distribution file: $required");
            }
        }
        foreach (['.github', 'tests', 'vendor', 'composer.lock'] as $excluded) {
            if (file_exists("$root/$excluded")) {
                throw new RuntimeException("Unexpected distribution file: $excluded");
            }
        }
        $publicDocs = ['README.md', 'CHANGELOG.md', 'SECURITY.md'];
        foreach (glob("$root/*.md") ?: [] as $file) {
            if (!in_array(basename($file), $publicDocs, true)) {
                throw new RuntimeException('Unexpected top-level document: ' . basename($file));
            }
        }
        if (array_map('basename', glob("$root/docs/*", GLOB_ONLYDIR) ?: []) !== ['services']) {
            throw new RuntimeException('Only service guides should be nested under docs.');
        }
        if (Composer\InstalledVersions::getPrettyVersion($package) !== '1.0.0') {
            throw new RuntimeException('Unexpected installed candidate version.');
        }
        echo 'Candidate archive SHA-256: ' . hash_file('sha256', $zip) . PHP_EOL;
    }
    if (class_exists(Google\FlatBuffers\ByteBuffer::class) || class_exists(PHPUnit\Framework\TestCase::class)) {
        throw new RuntimeException('Unexpected development dependencies.');
    }
    $body = '{"code":"Ok","waypoints":[{"location":[1,2],"distance":3}]}';
    $stub = new MockHandler([new Response(200, [], $body)]);
    $client = ClientFactory::create(
        'https://host.invalid',
        apiKey: 'example',
        httpClient: new Client(['handler' => $stub]),
    );
    $points = [Coordinate::fromLngLat(1, 2)];
    if ($client->nearest(new NearestRequest($points))->waypoints[0]->distance !== 3.0) {
        throw new RuntimeException('JSON hydration failed.');
    }
    if ($stub->getLastRequest()?->getHeaderLine('X-API-Key') !== 'example') {
        throw new RuntimeException('API key missing.');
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
