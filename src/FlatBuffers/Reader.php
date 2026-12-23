<?php

declare(strict_types=1);

namespace PhpOsrm\FlatBuffers;

use Google\FlatBuffers\ByteBuffer;
use Google\FlatBuffers\Table;
use osrm\engine\api\fbresult\FBResult;
use osrm\engine\api\fbresult\Fields;
use osrm\engine\api\fbresult\Position;
use osrm\engine\api\fbresult\Uint64Pair;
use UnexpectedValueException;

/** @internal The PHP runtime has no verifier and silently truncates strings. */
final class Reader
{
    private ByteBuffer $buffer;
    private int $remaining;

    /** @var array<string, array<string, string>> */
    private array $fields;

    public function __construct(string $body)
    {
        $this->buffer = new ByteBuffer(0);
        $this->buffer->_buffer = $body;
        $this->buffer->setPosition(0);
        $this->remaining = strlen($body);
        $this->fields = Fields::TABLES;
    }

    public function read(): \stdClass
    {
        if ($this->buffer->capacity() % 4 !== 0) {
            throw new UnexpectedValueException();
        }
        $root = $this->offset(0);
        return $this->table(FBResult::getRootAsFBResult($this->buffer), $root);
    }

    private function offset(int $at): int
    {
        $distance = $this->buffer->getInt($at);
        if ($distance < 4 || $distance % 4 !== 0) {
            throw new UnexpectedValueException();
        }
        return $at + $distance;
    }

    private function table(Table $table, int $at): \stdClass
    {
        $bb = $this->buffer;
        $vtable = $at - $bb->getInt($at);
        $length = $bb->getShort($vtable);
        $size = $bb->getShort($vtable + 2);
        if (
            $vtable < 4 || $vtable % 2 || $length < 4 || $length % 2 || $size < 4
            || ($vtable < $at + $size && $at < $vtable + $length)
        ) {
            throw new UnexpectedValueException();
        }
        $bb->assertOffsetAndLength($vtable, $length);
        $bb->assertOffsetAndLength($at, $size);
        $name = (new \ReflectionClass($table))->getShortName();
        $slot = 2;
        $data = new \stdClass();
        foreach ($this->fields[$name] as $key => $type) {
            $slot += 2;
            $field = $slot < $length ? $bb->getShort($vtable + $slot) : 0;
            $getter = 'get' . str_replace('_', '', ucwords($key, '_'));
            if ($field === 0) {
                // Scalars omitted by the builder still have schema defaults.
                if (in_array($type, ['bool', 'ubyte', 'ushort', 'uint', 'float', 'double', 'Turn', 'ManeuverType'])) {
                    $data->$key = $table->$getter();
                }
                continue;
            }
            $pos = $at + $field;
            if ($field < 4 || $field + self::width($type) > $size || $pos % self::alignment($type) !== 0) {
                throw new UnexpectedValueException();
            }
            if ($type[0] !== '[') {
                $data->$key = $this->value($type, $pos, $table->$getter());
                continue;
            }
            $data->$key = $this->vector($table, $getter, substr($type, 1, -1), $pos);
        }
        return Decoder::normalize($name, $data);
    }

    // Structs align to their largest member, not the size of the whole struct.
    private static function alignment(string $type): int
    {
        return match ($type) {
            'Position' => 4,
            'Uint64Pair' => 8,
            default => self::width($type),
        };
    }

    private static function width(string $type): int
    {
        return match ($type) {
            'bool', 'ubyte', 'Turn', 'ManeuverType' => 1,
            'short', 'ushort' => 2,
            'double', 'Position' => 8,
            'Uint64Pair' => 16,
            default => 4,
        };
    }

    /** @return list<mixed> */
    private function vector(Table $table, string $getter, string $type, int $pos): array
    {
        $start = $this->offset($pos);
        if (($start + 4) % self::alignment($type) !== 0) {
            throw new UnexpectedValueException();
        }
        $count = $this->buffer->getInt($start);
        $width = self::width($type);
        // Bound cumulative traversal even if many offsets alias one vector.
        $this->remaining -= $count;
        if ($count < 0 || $this->remaining < 0 || $start + 4 + $count * $width > $this->buffer->capacity()) {
            throw new UnexpectedValueException();
        }
        $items = [];
        for ($i = 0; $i < $count; ++$i) {
            $items[] = $this->value($type, $start + 4 + $i * $width, $table->$getter($i));
        }
        return $items;
    }

    private function value(string $type, int $pos, mixed $value): mixed
    {
        if ($value instanceof Table) {
            return $this->table($value, $this->offset($pos));
        }
        if ($value instanceof Position) {
            $lng = $value->getLongitude();
            $lat = $value->getLatitude();
            if (!is_finite($lng) || !is_finite($lat) || abs($lng) > 180 || abs($lat) > 90) {
                throw new UnexpectedValueException();
            }
            return [$lng, $lat];
        }
        if ($value instanceof Uint64Pair) {
            return [$value->getFirst(), $value->getSecond()];
        }
        if ($type === 'string') {
            $offset = $this->offset($pos);
            $length = $this->buffer->getInt($offset);
            $this->remaining -= $length;
            if (
                !is_string($value) || $length !== strlen($value) || $this->remaining < 0
                || ($this->buffer->_buffer[$offset + 4 + $length] ?? null) !== "\0" || !preg_match('//u', $value)
            ) {
                throw new UnexpectedValueException();
            }
        }
        if (is_float($value) && !is_finite($value)) {
            throw new UnexpectedValueException();
        }
        return $value;
    }
}
