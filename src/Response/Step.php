<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

final readonly class Step
{
    public float $distance;
    public float $duration;
    public ?float $weight;
    public string|LineString $geometry;
    public ?string $name;
    public ?string $ref;
    public ?string $pronunciation;
    public ?string $destinations;
    public ?string $exits;
    public ?string $rotary_name;
    public ?string $rotary_pronunciation;
    public string $mode;
    public string $driving_side;
    public Maneuver $maneuver;
    /** @var list<Intersection> */
    public array $intersections;

    public function __construct(Field $field)
    {
        $this->distance = $field->get('distance')->number();
        $this->duration = $field->get('duration')->number();
        $this->weight = $field->optional('weight')?->number();
        $this->geometry = $field->get('geometry')->geometry();
        $this->name = $field->optional('name')?->text();
        $this->ref = $field->optional('ref')?->text();
        $this->pronunciation = $field->optional('pronunciation')?->text();
        $this->destinations = $field->optional('destinations')?->text();
        $this->exits = $field->optional('exits')?->text();
        $this->rotary_name = $field->optional('rotary_name')?->text();
        $this->rotary_pronunciation = $field->optional('rotary_pronunciation')?->text();
        $this->mode = $field->get('mode')->text();
        $this->driving_side = $field->get('driving_side')->text();
        $this->maneuver = new Maneuver($field->get('maneuver'));
        $this->intersections = $field->get('intersections')->map(static fn(Field $v) => new Intersection($v));
    }
}
