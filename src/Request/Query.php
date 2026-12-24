<?php

declare(strict_types=1);

namespace PhpOsrm\Request;

use PhpOsrm\Decimal;
use PhpOsrm\Exception\ValidationException;
use PhpOsrm\ValueObject\Bearing;
use PhpOsrm\ValueObject\Coordinate;
use PhpOsrm\ValueObject\EncodedPolyline;

/** @internal */
final readonly class Query
{
    public int $count;
    public string $path;

    /** @param array<mixed>|EncodedPolyline $coordinates */
    public function __construct(array|EncodedPolyline $coordinates, bool $nearest = false)
    {
        $this->count = $coordinates instanceof EncodedPolyline ? $coordinates->count : count($coordinates);
        if ($nearest && $this->count !== 1) {
            throw new ValidationException('Nearest requires exactly one coordinate.');
        }
        if (!$nearest && $this->count < 2) {
            throw new ValidationException('At least two coordinates are required.');
        }
        if ($coordinates instanceof EncodedPolyline) {
            $this->path = (string) $coordinates;
        } else {
            self::checkList($coordinates, Coordinate::class);
            $this->path = implode(';', $coordinates);
        }
    }

    /**
     * @template T of object
     * @param array<mixed> $values
     * @param class-string<T> $class
     * @phpstan-assert non-empty-list<T> $values
     */
    private static function checkList(array $values, string $class): void
    {
        if (!$values || !array_is_list($values)) {
            throw new ValidationException('Expected a non-empty list.');
        }
        foreach ($values as $value) {
            if (!$value instanceof $class) {
                throw new ValidationException("Expected $class.");
            }
        }
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, string>
     */
    public function serialize(array $options): array
    {
        $result = [];
        foreach ($options as $name => $value) {
            if ($value === null) {
                continue;
            }
            $result[$name] = match (true) {
                is_array($value) => $this->elements($name, $value),
                is_bool($value) => $value ? 'true' : 'false',
                is_int($value) => (string) $value,
                is_float($value) && is_finite($value) && $value > 0 => Decimal::format($value),
                $value instanceof \BackedEnum => (string) $value->value,
                default => throw new ValidationException("Invalid $name."),
            };
        }
        return $result;
    }

    /** @param array<mixed> $values */
    private function elements(string $name, array $values): string
    {
        if ($name === 'annotations') {
            self::checkList($values, Annotation::class);
            return implode(',', array_column($values, 'value'));
        }
        $positional = in_array($name, ['bearings', 'radiuses', 'hints', 'approaches', 'timestamps'], true);
        if (!$values || !array_is_list($values) || ($positional && count($values) !== $this->count)) {
            throw new ValidationException("Invalid list for $name.");
        }
        $parts = [];
        $previous = -1;
        foreach ($values as $value) {
            if ($positional && $name !== 'timestamps' && $value === null) {
                $parts[] = '';
                continue;
            }
            $valid = match ($name) {
                'bearings' => $value instanceof Bearing,
                'approaches' => $value instanceof Approach,
                // v6.0.0 encodes each segment as 112 URL-safe base64 characters.
                'hints' => is_string($value) && strlen($value) % 112 === 0
                    && preg_match('/^[A-Za-z0-9_-]+$/D', $value),
                'exclude' => is_string($value) && preg_match('/^[a-zA-Z0-9]+$/D', $value),
                'radiuses' => $value === Radius::Unlimited
                    || ((is_int($value) || is_float($value)) && is_finite($value) && $value >= 0),
                'timestamps' => is_int($value) && $value >= 0 && $value >= $previous && $value <= 4294967295,
                'waypoints' => is_int($value) && $value > $previous && $value < $this->count,
                'sources', 'destinations' => is_int($value) && $value >= 0 && $value < $this->count,
                default => false,
            };
            if (!$valid) {
                throw new ValidationException("Invalid element in $name.");
            }
            $parts[] = match (true) {
                $value instanceof \BackedEnum => $value->value,
                $value instanceof Bearing, is_string($value) => (string) $value,
                is_float($value) => Decimal::format($value),
                default => json_encode($value, JSON_THROW_ON_ERROR),
            };
            $previous = $value;
        }
        if ($name === 'waypoints' && ($values[0] !== 0 || $previous !== $this->count - 1)) {
            throw new ValidationException('Waypoints must include both endpoints.');
        }
        return implode($name === 'exclude' ? ',' : ';', $parts);
    }
}
