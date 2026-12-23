<?php

declare(strict_types=1);

namespace PhpOsrm\Request;

enum Geometry: string
{
    case Polyline = 'polyline';
    case Polyline6 = 'polyline6';
    case GeoJson = 'geojson';
}
