<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use PhpOsrm\Exception\ResponseException;
use Psr\Http\Message\ResponseInterface;

final readonly class TileResponse
{
    public string $body;

    public function __construct(ResponseInterface $response)
    {
        $body = (string) $response->getBody();
        $type = strtolower($response->getHeaderLine('Content-Type'));
        if ($response->getStatusCode() !== 200 || str_contains($type, 'json') || str_contains($type, 'text/')) {
            $error = json_decode($body);
            $code = $error instanceof \stdClass ? ($error->code ?? null) : null;
            throw new ResponseException($response->getStatusCode(), is_string($code) ? $code : null);
        }
        $this->body = $body;
    }
}
