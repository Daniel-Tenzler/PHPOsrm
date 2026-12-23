<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

final readonly class LineString
{
    public string $type;
    /** @var list<array{float,float}> */
    public array $coordinates;

    public function __construct(Field $field)
    {
        $type = $field->get('type');
        $this->type = $type->text() === 'LineString' ? 'LineString' : $type->invalid();
        $this->coordinates = $field->get('coordinates')->map(static fn(Field $v) => $v->position());
    }
}
