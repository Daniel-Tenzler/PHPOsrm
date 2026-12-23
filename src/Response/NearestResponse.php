<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use Psr\Http\Message\ResponseInterface;

final readonly class NearestResponse extends JsonResponse
{
    /** @var list<\stdClass>|null */
    public ?array $waypoints;

    public function __construct(ResponseInterface $response)
    {
        parent::__construct($response);
        $this->waypoints = $this->objects('waypoints');
    }
}
