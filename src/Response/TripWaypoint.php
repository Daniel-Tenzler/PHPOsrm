<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

final readonly class TripWaypoint extends Waypoint
{
    public int $trips_index;
    public int $waypoint_index;

    public function __construct(Field $field)
    {
        parent::__construct($field);
        $this->trips_index = $field->get('trips_index')->index();
        $this->waypoint_index = $field->get('waypoint_index')->index();
    }
}
