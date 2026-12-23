<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use PhpOsrm\ResponseFormat;
use Psr\Http\Message\ResponseInterface;
use PhpOsrm\Exception\ResponseException;

final readonly class MatchResponse extends JsonResponse
{
    /** @var list<Route> */
    public array $matchings;

    /** @var list<\stdClass|null>|null */
    public ?array $tracepoints;

    public function __construct(ResponseInterface $response, ResponseFormat $format = ResponseFormat::Json)
    {
        parent::__construct($response, $format, 'match');
        $this->matchings = $this->routesFrom('matchings');
        $this->tracepoints = $this->tracepointsFromData();
    }

    /** @return list<\stdClass|null>|null */
    private function tracepointsFromData(): ?array
    {
        $points = $this->data->tracepoints ?? null;
        if ($points === null) {
            return null;
        }
        if (!is_array($points) || !array_is_list($points)) {
            throw new ResponseException(200);
        }
        $result = [];
        foreach ($points as $point) {
            if ($point !== null && !$point instanceof \stdClass) {
                throw new ResponseException(200);
            }
            $result[] = $point;
        }
        return $result;
    }
}
