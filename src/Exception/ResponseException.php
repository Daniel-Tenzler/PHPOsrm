<?php

declare(strict_types=1);

namespace PhpOsrm\Exception;

class ResponseException extends \RuntimeException implements OsrmException
{
    public function __construct(
        public readonly int $status,
        #[\SensitiveParameter] public readonly ?string $osrmCode = null,
        public readonly ?string $fieldPath = null,
    ) {
        $where = $fieldPath === null ? '' : " at $fieldPath";
        parent::__construct("Unexpected OSRM response$where (HTTP $status).");
    }

    /** @internal Never interpolate server-controlled text into diagnostics. */
    public static function failure(int $status, #[\SensitiveParameter] mixed $code = null): self
    {
        $code = is_string($code) && $code !== '' && $code !== 'Ok' ? $code : null;
        if ($status === 401 || $status === 403) {
            return new AuthenticationException($status, $code);
        }
        $class = match ($code) {
            null => MalformedResponseException::class,
            'NoRoute' => NoRouteException::class,
            'NoSegment' => NoSegmentException::class,
            'NoTable' => NoTableException::class,
            'NoMatch' => NoMatchException::class,
            'NoTrips' => NoTripsException::class,
            'TooBig' => TooBigException::class,
            'InvalidUrl', 'InvalidService', 'InvalidVersion', 'InvalidOptions',
            'InvalidQuery', 'InvalidValue', 'NotImplemented' => InvalidRequestException::class,
            default => ApiException::class,
        };
        return new $class($status, $code);
    }
}
