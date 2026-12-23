<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use PhpOsrm\ResponseFormat;
use Psr\Http\Message\ResponseInterface;

final readonly class TableResponse extends JsonResponse
{
    /** @var list<list<int|float|null>>|null */
    public ?array $durations;
    /** @var list<list<int|float|null>>|null */
    public ?array $distances;
    /** @var list<Waypoint>|null */
    public ?array $sources;
    /** @var list<Waypoint>|null */
    public ?array $destinations;
    /** @var list<array{int,int}>|null */
    public ?array $fallbackSpeedCells;

    public function __construct(ResponseInterface $response, ResponseFormat $format = ResponseFormat::Json)
    {
        parent::__construct($response, $format, 'table');
        $this->sources = $this->objects('sources');
        $this->destinations = $this->objects('destinations');
        $this->durations = $this->matrix('durations');
        $this->distances = $this->matrix('distances', $this->durations);
        $matrix = $this->durations ?? $this->distances ?? $this->root->get('durations')->invalid();
        $this->fallbackSpeedCells = $this->root->optional('fallback_speed_cells')?->map(
            static function (Field $v) use ($matrix) {
                $pair = $v->map(static fn(Field $id) => $id->index());
                if (count($pair) !== 2 || !array_key_exists($pair[1], $matrix[$pair[0]] ?? [])) {
                    $v->invalid();
                }
                return [$pair[0], $pair[1]];
            }
        );
    }

    /**
     * @param list<list<int|float|null>>|null $reference
     * @return list<list<int|float|null>>|null
     */
    private function matrix(string $name, ?array $reference = null): ?array
    {
        $field = $this->root->optional($name);
        if ($field === null) {
            return null;
        }
        $columns = $this->destinations ?? ($reference[0] ?? null);
        $width = $columns === null ? null : count($columns);
        $rows = $field->map(static function (Field $row) use (&$width) {
            $cells = $row->map(static fn(Field $cell) => $cell->nullable()?->number());
            $width ??= count($cells);
            if (!$cells || count($cells) !== $width) {
                $row->invalid();
            }
            return $cells;
        });
        if (!$rows || count($rows) !== count($this->sources ?? $reference ?? $rows)) {
            $field->invalid();
        }
        return $rows;
    }
}
