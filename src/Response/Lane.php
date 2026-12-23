<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

final readonly class Lane
{
    /** @var list<string> */
    public array $indications;
    public bool $valid;

    public function __construct(Field $field)
    {
        $this->indications = $field->get('indications')->map(static fn(Field $v) => $v->text());
        $this->valid = $field->get('valid')->boolean();
    }
}
