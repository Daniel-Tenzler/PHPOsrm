<?php

declare(strict_types=1);

namespace PhpOsrm;

use Google\FlatBuffers\ByteBuffer;
use PhpOsrm\Exception\ConfigurationException;

enum ResponseFormat
{
    case Json;
    case FlatBuffers;

    /** @internal */
    public function path(string $path): string
    {
        if ($this === self::Json) {
            return $path;
        }
        self::requireRuntime();
        // OSRM parses the suffix dot as a decimal point after an integer latitude.
        return $path . (preg_match('/,-?\d+$/D', $path) ? '.0' : '') . '.flatbuffers';
    }

    /** @internal */
    public static function requireRuntime(): void
    {
        if (!class_exists(ByteBuffer::class)) {
            throw new ConfigurationException(
                'Run composer require "google/flatbuffers:^25.12.19 || ^26.0.0" to decode FlatBuffers.'
            );
        }
        if (PHP_INT_SIZE !== 8 || !ByteBuffer::isLittleEndian()) {
            throw new ConfigurationException('FlatBuffers requires 64-bit little-endian PHP.');
        }
    }
}
