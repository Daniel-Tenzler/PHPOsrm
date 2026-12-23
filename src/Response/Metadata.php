<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

final readonly class Metadata
{
    /** @var list<string> */
    public array $datasource_names;

    public function __construct(Field $field)
    {
        $this->datasource_names = $field->get('datasource_names')->map(static fn(Field $v) => $v->text());
    }
}
