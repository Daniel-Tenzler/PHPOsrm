<?php

declare(strict_types=1);

namespace PhpOsrm\Exception;

final class ResponseException extends \RuntimeException implements OsrmException
{
    public function __construct(public readonly int $status, public readonly ?string $osrmCode = null)
    {
        parent::__construct("Unexpected OSRM response (HTTP $status).");
    }
}
