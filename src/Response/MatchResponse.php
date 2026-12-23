<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use PhpOsrm\ResponseFormat;
use Psr\Http\Message\ResponseInterface;

final readonly class MatchResponse extends JsonResponse
{
    /** @var non-empty-list<Matching> */
    public array $matchings;
    /** @var list<Tracepoint|null>|null */
    public ?array $tracepoints;

    public function __construct(ResponseInterface $response, ResponseFormat $format = ResponseFormat::Json)
    {
        parent::__construct($response, $format, 'match');
        $this->matchings = $this->routesFrom('matchings', Matching::class);
        $this->tracepoints = $this->root->optional('tracepoints')?->map(
            static fn(Field $v) => $v->nullable() === null ? null : new Tracepoint($v)
        );
    }
}
