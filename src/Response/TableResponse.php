<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use PhpOsrm\ResponseFormat;
use Psr\Http\Message\ResponseInterface;
use PhpOsrm\Exception\ResponseException;

final readonly class TableResponse extends JsonResponse
{
    /** @var list<list<int|float|null>>|null */
    public ?array $durations;

    /** @var list<list<int|float|null>>|null */
    public ?array $distances;

    /** @var list<\stdClass>|null */
    public ?array $sources;

    /** @var list<\stdClass>|null */
    public ?array $destinations;

    /** @var list<list<int|float|null>>|null */
    public ?array $fallbackSpeedCells;

    public function __construct(ResponseInterface $response, ResponseFormat $format = ResponseFormat::Json)
    {
        parent::__construct($response, $format, 'table');
        $this->durations = $this->matrix('durations');
        $this->distances = $this->matrix('distances');
        $this->sources = $this->objects('sources');
        $this->destinations = $this->objects('destinations');
        $this->fallbackSpeedCells = $this->matrix('fallback_speed_cells');
        if ($this->durations === null && $this->distances === null) {
            throw new ResponseException(200);
        }
    }

    /** @return list<list<int|float|null>>|null */
    private function matrix(string $name): ?array
    {
        $rows = $this->data->$name ?? null;
        if ($rows === null) {
            return null;
        }
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new ResponseException(200);
        }
        $matrix = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !array_is_list($row)) {
                throw new ResponseException(200);
            }
            $cells = [];
            foreach ($row as $cell) {
                if ($cell !== null && !is_int($cell) && !is_float($cell)) {
                    throw new ResponseException(200);
                }
                $cells[] = $cell;
            }
            $matrix[] = $cells;
        }
        return $matrix;
    }
}
