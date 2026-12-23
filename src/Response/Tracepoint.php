<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

final readonly class Tracepoint extends Waypoint
{
    public int $matchings_index;
    public ?int $waypoint_index;
    public int $alternatives_count;

    public function __construct(Field $field)
    {
        parent::__construct($field);
        $this->matchings_index = $field->get('matchings_index')->index();
        $this->waypoint_index = $field->get('waypoint_index')->nullable()?->index();
        $this->alternatives_count = $field->get('alternatives_count')->index();
    }
}
