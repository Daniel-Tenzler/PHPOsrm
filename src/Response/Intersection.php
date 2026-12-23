<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

final readonly class Intersection
{
    /** @var array{float,float} */
    public array $location;
    /** @var list<int> */
    public array $bearings;
    /** @var list<bool> */
    public array $entry;
    public ?int $in;
    public ?int $out;
    /** @var list<string>|null */
    public ?array $classes;
    /** @var list<Lane>|null */
    public ?array $lanes;

    public function __construct(Field $field)
    {
        $this->location = $field->get('location')->position();
        $this->bearings = $field->get('bearings')->map(static fn(Field $v) => $v->index(359));
        $this->entry = $field->get('entry')->map(static fn(Field $v) => $v->boolean());
        if (count($this->bearings) !== count($this->entry)) {
            $field->get('entry')->invalid();
        }
        $last = count($this->bearings) - 1;
        $this->in = $field->optional('in')?->index($last);
        $this->out = $field->optional('out')?->index($last);
        $this->classes = $field->optional('classes')?->map(static fn(Field $v) => $v->text());
        $this->lanes = $field->optional('lanes')?->map(static fn(Field $v) => new Lane($v));
    }
}
