<?php

declare(strict_types=1);

const CRITICAL_MODULES = [
    'app/Actions/Booking',
    'app/Actions/Payment',
    'app/Actions/Ticket',
    'app/Actions/Auth',
    'app/Actions/Fortify',
];

/** @var list<string> $args */
$args = $_SERVER['argv'] ?? [];
$cloverPath = $args[1] ?? null;
$rawMinPercent = $args[2] ?? '80';

if (! is_string($cloverPath) || $cloverPath === '') {
    fwrite(STDERR, "Usage: php scripts/check-critical-coverage.php <clover-xml-path> [min-percent]\n");
    exit(1);
}

if (! is_numeric($rawMinPercent)) {
    fwrite(STDERR, "Minimum coverage percentage must be numeric.\n");
    exit(1);
}

$minPercent = (float) $rawMinPercent;

if ($minPercent <= 0.0 || $minPercent > 100.0) {
    fwrite(STDERR, "Minimum coverage percentage must be between 0 (exclusive) and 100.\n");
    exit(1);
}

if (! is_file($cloverPath) || ! is_readable($cloverPath)) {
    fwrite(STDERR, sprintf("Clover XML file not found or unreadable: %s\n", $cloverPath));
    exit(1);
}

$previousLibxmlErrors = libxml_use_internal_errors(true);
$xml = simplexml_load_file($cloverPath);
$libxmlErrors = libxml_get_errors();
libxml_clear_errors();
libxml_use_internal_errors($previousLibxmlErrors);

if ($xml === false || $libxmlErrors !== []) {
    fwrite(STDERR, sprintf("Invalid Clover XML file: %s\n", $cloverPath));
    exit(1);
}

$fileNodes = $xml->xpath('//file');

if (! is_array($fileNodes)) {
    fwrite(STDERR, "Failed to query file metrics from Clover XML.\n");
    exit(1);
}

/** @var array<string, array{statements: int, covered: int}> $moduleTotals */
$moduleTotals = [];

foreach (CRITICAL_MODULES as $module) {
    $moduleTotals[$module] = ['statements' => 0, 'covered' => 0];
}

foreach ($fileNodes as $fileNode) {
    $normalizedPath = '/'.ltrim(str_replace('\\', '/', (string) $fileNode['name']), '/');
    $metrics = $fileNode->metrics;

    if ($metrics === null) {
        continue;
    }

    $statements = (int) $metrics['statements'];
    $covered = (int) $metrics['coveredstatements'];

    foreach (CRITICAL_MODULES as $module) {
        if (str_contains($normalizedPath, '/'.$module.'/')) {
            $current = $moduleTotals[$module];
            $moduleTotals[$module] = [
                'statements' => $current['statements'] + $statements,
                'covered' => $current['covered'] + $covered,
            ];
        }
    }
}

$checkedModules = 0;
$hasFailure = false;

foreach ($moduleTotals as $module => $totals) {
    if ($totals['statements'] === 0) {
        fwrite(STDOUT, sprintf("[SKIP] %s: 0 statements\n", $module));

        continue;
    }

    $checkedModules++;
    $percentage = ($totals['covered'] / $totals['statements']) * 100;
    $status = $percentage >= $minPercent ? 'PASS' : 'FAIL';

    fwrite(STDOUT, sprintf(
        "[%s] %s: %s (%d/%d statements, min %.2f%%)\n",
        $status,
        $module,
        sprintf('%.2f%%', $percentage),
        $totals['covered'],
        $totals['statements'],
        $minPercent,
    ));

    if ($percentage < $minPercent) {
        $hasFailure = true;
    }
}

if ($checkedModules === 0) {
    fwrite(STDERR, "No executable statements found for any critical module in Clover XML.\n");
    exit(1);
}

exit($hasFailure ? 1 : 0);
