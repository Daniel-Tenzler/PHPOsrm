<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

readonly class Waypoint
{
    /** @var array{float,float} */
    public array $location;
    public float $distance;
    public ?string $name;
    public ?string $hint;
    public ?string $ref;
    /** @var array{int|string,int|string}|null */
    public ?array $nodes;

    public function __construct(Field $field)
    {
        $this->location = $field->get('location')->position();
        $this->distance = $field->get('distance')->number();
        $this->name = $field->optional('name')?->text();
        $this->hint = $field->optional('hint')?->text();
        $this->ref = $field->optional('ref')?->text();
        $nodes = $field->optional('nodes');
        $ids = $nodes?->map(static fn(Field $v) => $v->node());
        if ($nodes !== null && count($ids) !== 2) {
            $nodes->invalid();
        }
        $this->nodes = $ids === null ? null : [$ids[0], $ids[1]];
    }
}
