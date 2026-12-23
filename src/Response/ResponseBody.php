<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use PhpOsrm\Exception\TransportException;
use Psr\Http\Message\ResponseInterface;

/** @internal A PSR-7 body can fail lazily, after sendRequest() succeeded. */
final class ResponseBody
{
    public static function read(#[\SensitiveParameter] ResponseInterface $response): string
    {
        try {
            return (string) $response->getBody();
        } catch (\RuntimeException) {
            throw new TransportException('Cannot read OSRM response body.');
        }
    }
}
