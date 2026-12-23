<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

final readonly class Leg
{
    public float $distance;
    public float $duration;
    public ?float $weight;
    public ?string $summary;
    /** @var list<Step> */
    public array $steps;
    public ?Annotation $annotation;

    public function __construct(Field $field)
    {
        $this->distance = $field->get('distance')->number();
        $this->duration = $field->get('duration')->number();
        $this->weight = $field->optional('weight')?->number();
        $this->summary = $field->optional('summary')?->text();
        $this->steps = $field->optional('steps')?->map(static fn(Field $v) => new Step($v)) ?? [];
        $annotation = $field->optional('annotation');
        $this->annotation = $annotation === null ? null : new Annotation($annotation);
    }
}
