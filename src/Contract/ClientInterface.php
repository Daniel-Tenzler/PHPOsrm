<?php

declare(strict_types=1);

namespace PhpOsrm\Contract;

use Psr\Http\Message\ResponseInterface;

interface ClientInterface
{
    /**
     * @param array<string, string> $options Unencoded OSRM wire values.
     */
    public function request(string $service, string $profile, string $payload, array $options = []): ResponseInterface;
}
