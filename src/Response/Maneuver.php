<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

final readonly class Maneuver
{
    /** @var array{float,float} */
    public array $location;
    public int $bearing_before;
    public int $bearing_after;
    public string $type;
    public ?string $modifier;
    public ?int $exit;

    public function __construct(Field $field)
    {
        $this->location = $field->get('location')->position();
        $this->bearing_before = $field->get('bearing_before')->index(359);
        $this->bearing_after = $field->get('bearing_after')->index(359);
        $this->type = $field->get('type')->text();
        $this->modifier = $field->optional('modifier')?->text();
        $this->exit = $field->optional('exit')?->index();
    }
}
