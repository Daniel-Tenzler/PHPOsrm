<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use PhpOsrm\Exception\ResponseException;
use PhpOsrm\FlatBuffers\Decoder;
use PhpOsrm\ResponseFormat;
use Psr\Http\Message\ResponseInterface;

abstract readonly class JsonResponse
{
    public \stdClass $data;
    public ?string $dataVersion;
    protected Field $root;

    protected function __construct(ResponseInterface $response, ResponseFormat $format, string $service)
    {
        $body = ResponseBody::read($response);
        $status = $response->getStatusCode();
        $data = $format === ResponseFormat::Json
            ? json_decode($body, flags: JSON_BIGINT_AS_STRING)
            : Decoder::decode($body, $status, $service);
        $code = $data instanceof \stdClass ? ($data->code ?? null) : null;
        if ($status !== 200 || !$data instanceof \stdClass || (is_string($code) && $code !== '' && $code !== 'Ok')) {
            throw ResponseException::failure($status, $code);
        }
        $this->data = $data;
        $this->root = new Field($data);
        if ($code !== 'Ok') {
            $this->root->get('code')->invalid();
        }
        $this->dataVersion = $this->root->optional('data_version')?->text();
    }

    /** @return list<Waypoint>|null */
    protected function objects(string $field): ?array
    {
        return $this->root->optional($field)?->map(static fn(Field $v) => new Waypoint($v));
    }

    /**
     * @template T of Route
     * @param class-string<T> $class
     * @return non-empty-list<T>
     */
    protected function routesFrom(string $field, string $class): array
    {
        $list = $this->root->get($field);
        $routes = $list->map(static fn(Field $v) => new $class(
            $v->get('distance')->number(),
            $v->get('duration')->number(),
            $v->object(),
            $v,
        ));
        return $routes ?: $list->invalid();
    }
}
