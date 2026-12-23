<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use PhpOsrm\Exception\MalformedResponseException;
use stdClass;

/** @internal Cursor over a decoded success. Paths use only schema keys and list indices. */
final readonly class Field
{
    public function __construct(private mixed $value, private string $path = '$')
    {
    }

    public function invalid(): never
    {
        throw new MalformedResponseException(200, fieldPath: $this->path);
    }

    public function object(): stdClass
    {
        return $this->value instanceof stdClass ? $this->value : $this->invalid();
    }

    public function get(string $key): self
    {
        return $this->optional($key) ?? throw new MalformedResponseException(200, fieldPath: "$this->path.$key");
    }

    public function optional(string $key): ?self
    {
        $object = $this->object();
        return property_exists($object, $key) ? new self($object->$key, "$this->path.$key") : null;
    }

    public function nullable(): ?self
    {
        return $this->value === null ? null : $this;
    }

    /**
     * @template T
     * @param callable(self): T $read
     * @return list<T>
     */
    public function map(callable $read): array
    {
        if (!is_array($this->value) || !array_is_list($this->value)) {
            $this->invalid();
        }
        $items = [];
        foreach ($this->value as $i => $item) {
            $items[] = $read(new self($item, "{$this->path}[$i]"));
        }
        return $items;
    }

    public function number(): int|float
    {
        $v = $this->value;
        return is_int($v) || (is_float($v) && is_finite($v)) ? $v : $this->invalid();
    }

    public function index(int $maximum = PHP_INT_MAX): int
    {
        return is_int($this->value) && $this->value >= 0 && $this->value <= $maximum
            ? $this->value : $this->invalid();
    }

    public function node(): int|string
    {
        // OSRM JSON also serializes large integral node IDs in scientific notation.
        if (is_float($this->value) && $this->value >= 0 && $this->value <= min(PHP_INT_MAX, 9007199254740991)) {
            if (floor($this->value) === $this->value) {
                return (int) $this->value;
            }
        }
        return is_string($this->value) && preg_match('/^\d+$/D', $this->value) ? $this->value : $this->index();
    }

    public function text(): string
    {
        return is_string($this->value) ? $this->value : $this->invalid();
    }

    public function boolean(): bool
    {
        return is_bool($this->value) ? $this->value : $this->invalid();
    }

    /** @return array{float,float} */
    public function position(): array
    {
        $pair = $this->map(static fn(self $v): float => $v->number());
        if (count($pair) !== 2 || abs($pair[0]) > 180 || abs($pair[1]) > 90) {
            $this->invalid();
        }
        return [$pair[0], $pair[1]];
    }

    public function geometry(): string|LineString
    {
        return is_string($this->value) ? $this->value : new LineString($this);
    }
}
