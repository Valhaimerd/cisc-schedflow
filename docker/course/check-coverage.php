<?php

if ($argc !== 2 || ! is_file($argv[1])) {
    fwrite(STDERR, "Provide a PHPUnit Clover XML report.\n");
    exit(1);
}
$metrics = simplexml_load_file($argv[1])->project->metrics;
$total = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];
if ($total === 0) {
    fwrite(STDERR, "Coverage report contains no executable statements.\n");
    exit(1);
}
printf("Application line coverage: %d / %d (%.2f%%). Minimum: 60%%.\n", $covered, $total, 100 * $covered / $total);
exit($covered * 100 >= 60 * $total ? 0 : 1);
