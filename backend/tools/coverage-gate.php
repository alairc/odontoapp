<?php

declare(strict_types=1);

/*
 * Coverage gate of ADR-0003: Domain + Application >= 90%, global >= 80%.
 * Reads the Clover report written by `pest --coverage-clover`.
 *
 * Usage: php tools/coverage-gate.php <clover.xml> [global-min] [layer-min]
 */

const LAYER_PATTERN = '#/src/[^/]+/(Domain|Application)/#';

$report = $argv[1] ?? '';
$globalMin = (float) ($argv[2] ?? 80);
$layerMin = (float) ($argv[3] ?? 90);

if ($report === '' || ! is_file($report)) {
    fwrite(STDERR, "coverage-gate: relatório Clover não encontrado: '{$report}'\n");
    exit(2);
}

$xml = simplexml_load_file($report);

if ($xml === false) {
    fwrite(STDERR, "coverage-gate: relatório Clover inválido: {$report}\n");
    exit(2);
}

$totals = ['global' => [0, 0], 'layer' => [0, 0]];

foreach ($xml->xpath('//file') ?: [] as $file) {
    $metrics = $file->metrics;
    $statements = (int) $metrics['statements'];
    $covered = (int) $metrics['coveredstatements'];

    $totals['global'][0] += $statements;
    $totals['global'][1] += $covered;

    if (preg_match(LAYER_PATTERN, (string) $file['name']) === 1) {
        $totals['layer'][0] += $statements;
        $totals['layer'][1] += $covered;
    }
}

/**
 * @param  array{0: int, 1: int}  $total
 */
function check(string $label, array $total, float $min): bool
{
    [$statements, $covered] = $total;

    if ($statements === 0) {
        printf("%-22s sem código medido (mínimo %.1f%%)\n", $label, $min);

        return true;
    }

    $percent = $covered * 100 / $statements;
    $ok = $percent >= $min;
    printf("%-22s %6.2f%% (mínimo %.1f%%) %s\n", $label, $percent, $min, $ok ? 'OK' : 'ABAIXO');

    return $ok;
}

$globalOk = check('Global', $totals['global'], $globalMin);
$layerOk = check('Domain + Application', $totals['layer'], $layerMin);

exit($globalOk && $layerOk ? 0 : 1);
