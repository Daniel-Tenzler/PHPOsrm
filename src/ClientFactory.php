<?php

declare(strict_types=1);

namespace PhpOsrm;

use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Psr7\HttpFactory;
use PhpOsrm\Contract\ClientInterface;
use PhpOsrm\Exception\ConfigurationException;
use Psr\Http\Client\ClientInterface as HttpClient;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;

final class ClientFactory
{
    /** @param array<string, int> $serviceTtls */
    public static function create(
        #[\SensitiveParameter] string $baseUrl,
        #[\SensitiveParameter] ?string $apiKey = null,
        ?Authentication $authentication = null,
        ?HttpClient $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?LoggerInterface $logger = null,
        ResponseFormat $responseFormat = ResponseFormat::Json,
        ?CacheInterface $cache = null,
        int $cacheTtl = 300,
        array $serviceTtls = [],
        ?string $cacheScope = null,
        string $datasetRevision = '',
    ): ClientInterface {
        if ($apiKey !== null) {
            if ($authentication !== null) {
                throw new ConfigurationException('Supply either apiKey or authentication.');
            }
            $authentication = Authentication::header('X-API-Key', $apiKey);
        }

        return new Client(
            new Configuration($baseUrl, $authentication),
            $httpClient ?? new Guzzle(['connect_timeout' => 3, 'timeout' => 15]),
            $requestFactory ?? new HttpFactory(),
            $logger,
            $responseFormat,
            new ResponseCache($cache, $cacheTtl, $serviceTtls, $cacheScope, $datasetRevision, $logger),
        );
    }
}
