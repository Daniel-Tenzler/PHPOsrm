<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

readonly class Route
{
    public ?float $weight;
    public ?string $weight_name;
    public string|LineString|null $geometry;
    /** @var list<Leg> */
    public array $legs;

    public function __construct(
        public float $distance,
        public float $duration,
        public \stdClass $data,
        ?Field $field = null,
    ) {
        $field ??= new Field($data);
        $this->weight = $field->optional('weight')?->number();
        $this->weight_name = $field->optional('weight_name')?->text();
        $this->geometry = $field->optional('geometry')?->geometry();
        $this->legs = $field->get('legs')->map(static fn(Field $v) => new Leg($v));
        if (!$this->legs) {
            $field->get('legs')->invalid();
        }
    }
}
