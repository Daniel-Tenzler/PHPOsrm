<?php

declare(strict_types=1);

namespace PhpOsrm;

use PhpOsrm\Contract\ClientInterface;
use PhpOsrm\Exception\ConfigurationException;
use PhpOsrm\Exception\TransportException;
use PhpOsrm\Response\Success;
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
        private ResponseFormat $responseFormat = ResponseFormat::Json,
        private ResponseCache $cache = new ResponseCache(),
    ) {
    }

    public function route(RouteRequest $request): RouteResponse
    {
        $format = $request->responseFormat ?? $this->responseFormat;
        return $this->fetch('route', $request, $format, fn($response) => new RouteResponse($response, $format));
    }

    public function table(TableRequest $request): TableResponse
    {
        $format = $request->responseFormat ?? $this->responseFormat;
        return $this->fetch('table', $request, $format, fn($response) => new TableResponse($response, $format));
    }

    public function nearest(NearestRequest $request): NearestResponse
    {
        $format = $request->responseFormat ?? $this->responseFormat;
        return $this->fetch('nearest', $request, $format, fn($response) => new NearestResponse($response, $format));
    }

    public function match(MatchRequest $request): MatchResponse
    {
        $format = $request->responseFormat ?? $this->responseFormat;
        return $this->fetch('match', $request, $format, fn($response) => new MatchResponse($response, $format));
    }

    public function trip(TripRequest $request): TripResponse
    {
        $format = $request->responseFormat ?? $this->responseFormat;
        return $this->fetch('trip', $request, $format, fn($response) => new TripResponse($response, $format));
    }

    public function tile(TileRequest $request): TileResponse
    {
        return $this->fetch('tile', $request, null, fn($response) => new TileResponse($response));
    }

    /**
     * @template T of object
     * @param callable(ResponseInterface): T $hydrate
     * @return T
     */
    private function fetch(
        string $service,
        RouteRequest|TableRequest|NearestRequest|MatchRequest|TripRequest|TileRequest $request,
        ?ResponseFormat $format,
        callable $hydrate,
    ): object {
        $path = $format?->path($request->path) ?? $request->path;
        $options = $request instanceof TileRequest ? [] : $request->options;
        return $this->cache->remember(
            $this->configuration,
            $service,
            $request->profile,
            $path,
            $options,
            $format->name ?? 'mvt',
            fn() => $this->request($service, $request->profile, $path, $options),
            static function (ResponseInterface $response) use ($request, $hydrate) {
                $result = $hydrate($response);
                Success::validate($request, $result);
                return $result;
            },
        );
    }

    public function request(string $service, string $profile, string $payload, array $options = []): ResponseInterface
    {
        if (
            !in_array($service, ['route', 'table', 'nearest', 'match', 'trip', 'tile'], true)
            || !preg_match('/^[a-zA-Z0-9_.~:-]+$/D', $profile)
            || in_array($profile, ['.', '..'], true)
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
            try {
                $this->logger?->error('OSRM transport failed.', ['service' => $service]);
            } catch (\Throwable) {
                // Preserve the transport cause even if diagnostics fail.
            }
            throw new TransportException('OSRM transport failed.', previous: $error);
        }
    }
}
