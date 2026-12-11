<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

function projectRoot(): string
{
    return dirname(__DIR__, 2);
}

function readCiWorkflow(): string
{
    $workflowPath = projectRoot().'/.github/workflows/ci.yml';

    expect(is_file($workflowPath))->toBeTrue();

    $contents = file_get_contents($workflowPath);

    expect($contents)->not->toBeFalse();

    return (string) $contents;
}

function extractCiJobSection(string $workflow, string $jobId): string
{
    $pattern = sprintf('/^  %s:\n((?:    .*\n|\n)*)/m', preg_quote($jobId, '/'));
    $matched = preg_match($pattern, $workflow, $matches);

    expect($matched)->toBe(1);

    return $matches[0];
}

/**
 * @return array{exitCode: int|null, stdout: string, stderr: string}
 */
function runCoverageScriptWithXml(string $xmlContent, string $minPercent = '80'): array
{
    $tempFile = tempnam(sys_get_temp_dir(), 'clover_');

    expect($tempFile)->not->toBeFalse();

    $cloverPath = (string) $tempFile;

    try {
        file_put_contents($cloverPath, $xmlContent);

        $process = new Process([
            PHP_BINARY,
            projectRoot().'/scripts/check-critical-coverage.php',
            $cloverPath,
            $minPercent,
        ]);
        $process->run();

        return [
            'exitCode' => $process->getExitCode(),
            'stdout' => $process->getOutput(),
            'stderr' => $process->getErrorOutput(),
        ];
    } finally {
        if (is_file($cloverPath)) {
            unlink($cloverPath);
        }
    }
}

it('defines lightweight ci workflow with pinned action shas and immutable ghcr image build', function () {
    $root = projectRoot();

    expect(is_file($root.'/.github/workflows/tests.yml'))->toBeFalse();

    $workflow = readCiWorkflow();

    expect($workflow)
        ->toContain('pull_request:')
        ->toContain('branches: [main]')
        ->toContain("tags: ['v*.*.*']")
        ->toContain("cancel-in-progress: \${{ github.event_name == 'pull_request' }}");

    preg_match_all('/^\s*(?:-\s*)?uses:\s*([^\s#]+)/m', $workflow, $usesMatches);
    $actions = $usesMatches[1] ?? [];

    expect($actions)->not->toBeEmpty();

    foreach ($actions as $actionRef) {
        expect($actionRef)->toMatch('/^[^@]+@[0-9a-f]{40}$/');
    }

    $buildJob = extractCiJobSection($workflow, 'build-image');

    expect($buildJob)
        ->toContain("if: github.event_name == 'push' && (github.ref == 'refs/heads/main' || startsWith(github.ref, 'refs/tags/v'))")
        ->toContain('needs: [pint, frontend-lint, larastan, audit-deps, secret-detection, pest, vitest]')
        ->toContain('packages: write')
        ->toContain('target: runtime')
        ->toContain('./docker/php/Dockerfile')
        ->toContain("tr '[:upper:]' '[:lower:]'")
        ->toContain('ghcr.io/${repo_lower}:sha-${GITHUB_SHA::7}')
        ->not->toContain(':latest');

    $scanJob = extractCiJobSection($workflow, 'image-scan');

    expect($scanJob)
        ->toContain('needs: [build-image]')
        ->toContain('aquasecurity/trivy-action@')
        ->toContain("severity: 'HIGH,CRITICAL'")
        ->toContain("exit-code: '1'");
})->group('T-CI-01');

it('enforces pint, larastan, and frontend lint and type checks on pull requests', function () {
    $workflow = readCiWorkflow();

    $pintJob = extractCiJobSection($workflow, 'pint');
    expect($pintJob)
        ->toContain("if: github.event_name != 'schedule'")
        ->toContain('vendor/bin/pint --parallel --test');

    $larastanJob = extractCiJobSection($workflow, 'larastan');
    expect($larastanJob)
        ->toContain("if: github.event_name != 'schedule'")
        ->toContain('vendor/bin/phpstan analyse --memory-limit=1G');

    $frontendLintJob = extractCiJobSection($workflow, 'frontend-lint');
    expect($frontendLintJob)
        ->toContain("if: github.event_name != 'schedule'")
        ->toContain('php artisan wayfinder:generate --with-form')
        ->toContain('npm run check')
        ->toContain('npm run types:check');
})->group('T-CI-02');

it('runs pest with mysql, redis, architecture tests, and critical coverage thresholds', function () {
    $root = projectRoot();
    $workflow = readCiWorkflow();
    $pestJob = extractCiJobSection($workflow, 'pest');

    expect($pestJob)
        ->toContain('image: mysql:8.4.9')
        ->toContain('image: redis:7.4-alpine')
        ->toContain('coverage: pcov')
        ->toContain('npm run build')
        ->toContain('php artisan migrate --force')
        ->toContain('vendor/bin/pest --coverage --min=70')
        ->toContain('php scripts/check-critical-coverage.php');

    $phpunitXml = file_get_contents($root.'/phpunit.xml');
    expect($phpunitXml)
        ->not->toBeFalse()
        ->toContain('tests/Architecture');

    $passingXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<coverage>
    <project>
        <file name="/var/www/html/app/Actions/Fortify/CreateNewUser.php">
            <metrics statements="10" coveredstatements="9"/>
        </file>
    </project>
</coverage>
XML;

    $passingResult = runCoverageScriptWithXml($passingXml);
    expect($passingResult['exitCode'])->toBe(0)
        ->and($passingResult['stdout'])
        ->toContain('[PASS] app/Actions/Fortify: 90.00%')
        ->toContain('[SKIP] app/Actions/Booking: 0 statements');

    $failingXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<coverage>
    <project>
        <file name="/var/www/html/app/Actions/Fortify/CreateNewUser.php">
            <metrics statements="10" coveredstatements="5"/>
        </file>
    </project>
</coverage>
XML;

    $failingResult = runCoverageScriptWithXml($failingXml);
    expect($failingResult['exitCode'])->toBe(1)
        ->and($failingResult['stdout'])->toContain('[FAIL] app/Actions/Fortify: 50.00%');

    $emptyXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<coverage>
    <project>
        <file name="/var/www/html/app/Models/User.php">
            <metrics statements="10" coveredstatements="10"/>
        </file>
    </project>
</coverage>
XML;

    $emptyResult = runCoverageScriptWithXml($emptyXml);
    expect($emptyResult['exitCode'])->toBe(1)
        ->and($emptyResult['stderr'])->toContain('No executable statements found');
})->group('T-CI-03');

it('runs full feature test suite and provides pr checklist template', function () {
    $root = projectRoot();
    $workflow = readCiWorkflow();
    $pestJob = extractCiJobSection($workflow, 'pest');
    $phpunitXml = file_get_contents($root.'/phpunit.xml');

    expect($pestJob)->toContain('vendor/bin/pest --coverage --min=70')
        ->and($phpunitXml)->toContain('tests/Feature');

    $templatePath = $root.'/.github/PULL_REQUEST_TEMPLATE.md';
    expect(is_file($templatePath))->toBeTrue();

    $template = file_get_contents($templatePath);
    expect($template)
        ->not->toBeFalse()
        ->toContain('## Ringkasan')
        ->toContain('## Pengujian')
        ->toContain('## Daftar Periksa')
        ->toContain('FormRequest')
        ->toContain('CodeRabbit');
})->group('T-CI-04');

it('enforces vitest, pest route tests, and least-privilege workflow permissions', function () {
    $workflow = readCiWorkflow();

    expect($workflow)->toMatch('/^permissions:\n  contents: read$/m');

    $vitestJob = extractCiJobSection($workflow, 'vitest');
    expect($vitestJob)
        ->toContain("if: github.event_name != 'schedule'")
        ->toContain('php artisan wayfinder:generate --with-form')
        ->toContain('npm ci')
        ->toContain('npm run test');

    $pestJob = extractCiJobSection($workflow, 'pest');
    expect($pestJob)
        ->toContain("if: github.event_name != 'schedule'")
        ->toContain('vendor/bin/pest');
})->group('T-CI-05');

it('audits composer and npm dependencies on pull requests and weekly schedule', function () {
    $workflow = readCiWorkflow();

    expect($workflow)
        ->toContain('schedule:')
        ->toContain("cron: '0 2 * * 1'");

    $auditJob = extractCiJobSection($workflow, 'audit-deps');
    expect($auditJob)
        ->not->toContain("if: github.event_name != 'schedule'")
        ->toContain('composer audit --locked --no-interaction')
        ->toContain('npm audit --audit-level=high --package-lock-only');
})->group('T-CI-06');

it('scans full git history for secrets on pull requests and pushes', function () {
    $workflow = readCiWorkflow();
    $secretJob = extractCiJobSection($workflow, 'secret-detection');

    expect($secretJob)
        ->toContain("if: github.event_name != 'schedule'")
        ->toContain('fetch-depth: 0')
        ->toContain('persist-credentials: false')
        ->toContain('sha256sum -c -')
        ->toContain('gitleaks_8.30.1_linux_x64.tar.gz')
        ->toContain('--redact')
        ->toContain('${PR_BASE_SHA}..${PR_HEAD_SHA}');
})->group('T-CI-07');

it('verifies grant mapping in ci and fails when a migrated table is unmapped or stale', function (): void {
    $root = projectRoot();
    $workflow = readCiWorkflow();
    $pestJob = extractCiJobSection($workflow, 'pest');
    $buildJob = extractCiJobSection($workflow, 'build-image');

    expect($buildJob)->toContain('pest')
        ->and($pestJob)
        ->toContain('php artisan migrate --force')
        ->toContain('sh docker/mysql/grants.sh --apply')
        ->toContain('sh docker/mysql/grants.sh --check');

    $grantsScriptPath = $root.'/docker/mysql/grants.sh';
    $grantsScript = (string) file_get_contents($grantsScriptPath);

    preg_match_all('/^(?:RW_TABLES|APPEND_ONLY_TABLES|NO_GRANT_TABLES)="\n(.*?)\n"/ms', $grantsScript, $matches);
    $mappedTables = [];
    foreach ($matches[1] as $block) {
        foreach (preg_split('/\R/', trim($block)) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed !== '') {
                $mappedTables[] = $trimmed;
            }
        }
    }
    sort($mappedTables);

    $stubDir = sys_get_temp_dir().'/grants_stub_'.bin2hex(random_bytes(6));
    expect(mkdir($stubDir, 0755, true))->toBeTrue();

    $stubMysql = $stubDir.'/mysql';
    file_put_contents($stubMysql, "#!/bin/sh\nprintf '%s\\n' \"\${STUB_TABLES:-}\"\n");
    chmod($stubMysql, 0755);

    $baseEnv = [
        'PATH' => $stubDir.':'.(getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'),
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '3306',
        'DB_DATABASE' => 'richie_cinema_test',
        'MYSQL_ROOT_PASSWORD' => 'ci_throwaway_not_a_secret',
    ];

    try {
        $passing = new Process(
            ['sh', $grantsScriptPath, '--check'],
            $root,
            [...$baseEnv, 'STUB_TABLES' => implode("\n", $mappedTables)],
        );
        $passing->run();

        expect($passing->getExitCode())->toBe(0)
            ->and($passing->getOutput())->toContain('Grant mapping verified for richie_cinema_test.');

        $unmapped = new Process(
            ['sh', $grantsScriptPath, '--check'],
            $root,
            [...$baseEnv, 'STUB_TABLES' => implode("\n", [...$mappedTables, 'unmapped_catalog_probe'])],
        );
        $unmapped->run();

        expect($unmapped->getExitCode())->toBe(1)
            ->and($unmapped->getErrorOutput())
            ->toContain('Unmapped tables found in database richie_cinema_test:')
            ->toContain('unmapped_catalog_probe');

        $missingActual = array_values(array_diff($mappedTables, ['showtimes']));
        $stale = new Process(
            ['sh', $grantsScriptPath, '--check'],
            $root,
            [...$baseEnv, 'STUB_TABLES' => implode("\n", $missingActual)],
        );
        $stale->run();

        expect($stale->getExitCode())->toBe(1)
            ->and($stale->getErrorOutput())
            ->toContain('Mapped tables not found in database richie_cinema_test:')
            ->toContain('showtimes');
    } finally {
        @unlink($stubMysql);
        @rmdir($stubDir);
    }
})->group('T-CI-08');
