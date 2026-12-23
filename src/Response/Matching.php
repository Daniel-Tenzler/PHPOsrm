<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

final readonly class Matching extends Route
{
    public float $confidence;

    public function __construct(float $distance, float $duration, \stdClass $data, ?Field $field = null)
    {
        $field ??= new Field($data);
        parent::__construct($distance, $duration, $data, $field);
        $this->confidence = $field->get('confidence')->number();
        if ($this->confidence < 0 || $this->confidence > 1) {
            $field->get('confidence')->invalid();
        }
    }
}
