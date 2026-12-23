<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

final readonly class Annotation
{
    /** @var list<int|float>|null */
    public ?array $distance;
    /** @var list<int|float>|null */
    public ?array $duration;
    /** @var list<int|float>|null */
    public ?array $weight;
    /** @var list<int|float>|null */
    public ?array $speed;
    /** @var list<int>|null */
    public ?array $datasources;
    /** @var list<int|string>|null */
    public ?array $nodes;
    public ?Metadata $metadata;

    public function __construct(Field $field)
    {
        $number = static fn(Field $v) => $v->number();
        $this->distance = $field->optional('distance')?->map($number);
        $this->duration = $field->optional('duration')?->map($number);
        $this->weight = $field->optional('weight')?->map($number);
        $this->speed = $field->optional('speed')?->map($number);
        $this->datasources = $field->optional('datasources')?->map(static fn(Field $v) => $v->index());
        $this->nodes = $field->optional('nodes')?->map(static fn(Field $v) => $v->node());
        $metadata = $field->optional('metadata');
        $this->metadata = $metadata === null ? null : new Metadata($metadata);
    }
}
