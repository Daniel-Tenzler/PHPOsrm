<?php

declare(strict_types=1);

namespace PhpOsrm;

use PhpOsrm\Contract\ClientInterface;
use PhpOsrm\Exception\ConfigurationException;
use PhpOsrm\Exception\TransportException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface as HttpClient;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

final readonly class Client implements ClientInterface
{
    public function __construct(
        private Configuration $configuration,
        private HttpClient $httpClient,
        private RequestFactoryInterface $requestFactory,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function request(string $service, string $profile, string $payload, array $options = []): ResponseInterface
    {
        if (
            !in_array($service, ['route', 'table', 'nearest', 'match', 'trip', 'tile'], true)
            || !preg_match('/^[a-zA-Z0-9_-]+$/D', $profile)
            || in_array($payload, ['', '.', '..'], true)
        ) {
            throw new ConfigurationException('Invalid OSRM path.');
        }

        $auth = $this->configuration->authentication;
        if ($auth?->inQuery) {
            if (array_key_exists($auth->name, $options)) {
                throw new ConfigurationException('Authentication conflicts with a request option.');
            }
            $options[$auth->name] = $auth->value;
        }

        // Keep OSRM path grammar visible while escaping polyline data.
        $segment = strtr(rawurlencode($payload), ['%2C' => ',', '%3B' => ';', '%28' => '(', '%29' => ')']);
        $url = "{$this->configuration->baseUrl}/$service/v1/$profile/$segment";
        if ($options !== []) {
            $url .= '?' . http_build_query($options, '', '&', PHP_QUERY_RFC3986);
        }

        $request = $this->requestFactory->createRequest('GET', $url);
        if ($auth !== null && !$auth->inQuery) {
            $request = $request->withHeader($auth->name, $auth->value);
        }

        try {
            return $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface $error) {
            $this->logger?->error('OSRM transport failed.', ['service' => $service]);
            throw new TransportException('OSRM transport failed.', previous: $error);
        }
    }
}
