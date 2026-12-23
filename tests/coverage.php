<?php

declare(strict_types=1);

$report = simplexml_load_file(__DIR__ . '/../.phpunit.cache/clover.xml');
if ($report === false || !isset($report->project->metrics)) {
    throw new RuntimeException('Missing Clover metrics.');
}
$metrics = $report->project->metrics;
$lines = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];
printf("SDK line coverage: %d/%d (%.2f%%), required 80%%\n", $covered, $lines, 100 * $covered / max(1, $lines));
exit($lines > 0 && $covered * 100 >= 80 * $lines ? 0 : 1);
