<?php

declare(strict_types=1);

namespace PhpOsrm;

use GuzzleHttp\Psr7\Response;
use PhpOsrm\Exception\ConfigurationException;
use PhpOsrm\Response\ResponseBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;

/** @internal */
final readonly class ResponseCache
{
    /** @param array<string, int> $serviceTtls */
    public function __construct(
        private ?CacheInterface $cache = null,
        private int $ttl = 300,
        private array $serviceTtls = [],
        private ?string $scope = null,
        private string $revision = '',
        private ?LoggerInterface $logger = null,
    ) {
        if ($ttl < 0) {
            throw new ConfigurationException('Negative cache TTL.');
        }
        foreach ($serviceTtls as $service => $seconds) {
            if (
                !in_array($service, ['route', 'table', 'nearest', 'match', 'trip', 'tile'], true)
                || !self::validTtl($seconds)
            ) {
                throw new ConfigurationException('Invalid service cache TTL.');
            }
        }
    }

    private static function validTtl(mixed $seconds): bool
    {
        return is_int($seconds) && $seconds >= 0;
    }

    /**
     * @template T of object
     * @param array<string, string> $options
     * @param callable(): ResponseInterface $load
     * @param callable(ResponseInterface): T $hydrate
     * @return T
     */
    public function remember(
        Configuration $configuration,
        string $service,
        string $profile,
        string $path,
        array $options,
        string $representation,
        callable $load,
        callable $hydrate,
    ): object {
        $ttl = $this->serviceTtls[$service] ?? $this->ttl;
        $auth = $configuration->authentication;
        if ($this->cache === null || !$ttl || ($auth !== null && trim($this->scope ?? '') === '')) {
            return $hydrate($load());
        }

        ksort($options, SORT_STRING);
        $key = hash('sha256', serialize([
            'phposrm-v1', $configuration->baseUrl, $service, $profile, $path, $options,
            $representation, $this->revision, $this->scope, $auth?->name, $auth?->inQuery,
        ]));
        try {
            $entry = $this->cache->get($key);
            if ($entry !== null) {
                if (is_string($entry) && substr($entry, 0, 32) === self::checksum($key, substr($entry, 32))) {
                    return $hydrate(new Response(200, [], substr($entry, 32)));
                }
                $this->warn($service, 'corrupt');
            }
        } catch (\Throwable) {
            $this->warn($service, 'read');
        }

        $response = $load();
        // Buffer once even for non-seekable streams. Never persist headers.
        $body = ResponseBody::read($response);
        $result = $hydrate(new Response($response->getStatusCode(), [
            'Content-Type' => $response->getHeaderLine('Content-Type'),
        ], $body));
        if ($auth !== null && str_contains($body, preg_replace('/^Bearer /', '', $auth->value) ?? $auth->value)) {
            return $result;
        }
        try {
            if (!$this->cache->set($key, self::checksum($key, $body) . $body, $ttl)) {
                $this->warn($service, 'write');
            }
        } catch (\Throwable) {
            $this->warn($service, 'write');
        }
        return $result;
    }

    // Detect truncated or misplaced opaque tiles as well as structured bodies.
    private static function checksum(string $key, string $body): string
    {
        return hash('sha256', $key . $body, true);
    }

    private function warn(string $service, string $operation): void
    {
        try {
            $this->logger?->warning('OSRM cache failure.', compact('service', 'operation'));
        } catch (\Throwable) {
            // Diagnostics must not turn a cache outage into a request failure.
        }
    }
}
