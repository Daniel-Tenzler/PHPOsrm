<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use PhpOsrm\Exception\ResponseException;
use PhpOsrm\ResponseFormat;
use PhpOsrm\FlatBuffers\Decoder;
use Psr\Http\Message\ResponseInterface;

abstract readonly class JsonResponse
{
    public \stdClass $data;

    protected function __construct(ResponseInterface $response, ResponseFormat $format, string $service)
    {
        $body = (string) $response->getBody();
        $data = $format === ResponseFormat::Json
            ? json_decode($body, flags: JSON_BIGINT_AS_STRING)
            : Decoder::decode($body, $response->getStatusCode(), $service);
        $code = $data instanceof \stdClass ? ($data->code ?? null) : null;
        if ($response->getStatusCode() !== 200 || !$data instanceof \stdClass || $code !== 'Ok') {
            throw new ResponseException($response->getStatusCode(), is_string($code) ? $code : null);
        }
        $this->data = $data;
    }

    /** @return list<\stdClass>|null */
    protected function objects(string $field): ?array
    {
        $items = $this->data->$field ?? null;
        if ($items === null) {
            return null;
        }
        if (!is_array($items) || !array_is_list($items)) {
            throw new ResponseException(200);
        }
        $result = [];
        foreach ($items as $item) {
            if (!$item instanceof \stdClass) {
                throw new ResponseException(200);
            }
            $result[] = $item;
        }
        return $result;
    }

    /** @return list<Route> */
    protected function routesFrom(string $field): array
    {
        $items = $this->objects($field);
        if (!$items) {
            throw new ResponseException(200);
        }
        $routes = [];
        foreach ($items as $item) {
            $distance = $item->distance ?? null;
            $duration = $item->duration ?? null;
            if ((!is_float($distance) && !is_int($distance)) || (!is_float($duration) && !is_int($duration))) {
                throw new ResponseException(200);
            }
            $routes[] = new Route($distance, $duration, $item);
        }
        return $routes;
    }
}
