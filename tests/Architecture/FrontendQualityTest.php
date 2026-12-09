<?php

declare(strict_types=1);

it('forbids unsafe frontend APIs and raw HTML injection', function () {
    $root = dirname(__DIR__, 2);
    $directories = [
        $root.'/resources/js',
        $root.'/resources/views',
    ];

    $allowedExtensions = ['vue', 'ts', 'tsx', 'js', 'jsx', 'php'];
    $pattern = '/\bv-html\b|\blocalStorage\b|\bsessionStorage\b|\beval\s*\(/';
    $violations = [];

    foreach ($directories as $directory) {
        if (! is_dir($directory)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $filename = $file->getFilename();

            if (str_ends_with($filename, '.test.ts') || str_ends_with($filename, '.spec.ts')) {
                continue;
            }

            if (! in_array($file->getExtension(), $allowedExtensions, true)) {
                continue;
            }

            $contents = file_get_contents($file->getPathname());

            if ($contents === false) {
                continue;
            }

            if (preg_match($pattern, $contents, $matches) === 1) {
                $relativePath = str_replace($root.'/', '', $file->getPathname());
                $violations[] = "{$relativePath}: {$matches[0]}";
            }
        }
    }

    expect($violations)->toBeEmpty();
})->group('T-FE-17');

it('configures frontend lint, format, typecheck, and vitest checks', function () {
    $root = dirname(__DIR__, 2);

    $packageJsonRaw = file_get_contents($root.'/package.json');
    $viteConfigRaw = file_get_contents($root.'/vite.config.ts');
    $composerJsonRaw = file_get_contents($root.'/composer.json');

    expect($packageJsonRaw)->not->toBeFalse()
        ->and($viteConfigRaw)->not->toBeFalse()
        ->and($composerJsonRaw)->not->toBeFalse();

    /** @var array{scripts?: array<string, string>, devDependencies?: array<string, string>} $packageJson */
    $packageJson = json_decode((string) $packageJsonRaw, true, 512, JSON_THROW_ON_ERROR);

    /** @var array{scripts?: array<string, array<int, string>|string>} $composerJson */
    $composerJson = json_decode((string) $composerJsonRaw, true, 512, JSON_THROW_ON_ERROR);

    $scripts = $packageJson['scripts'] ?? [];
    $devDependencies = $packageJson['devDependencies'] ?? [];
    $ciCheck = $composerJson['scripts']['ci:check'] ?? [];

    expect($scripts)->toHaveKeys(['check', 'lint', 'format:check', 'types:check', 'test'])
        ->and($scripts['types:check'])->toContain('vue-tsc --noEmit')
        ->and($scripts['test'])->toContain('vp test')
        ->and($devDependencies)->toHaveKeys(['vite-plus', 'vue-tsc', '@vue/test-utils', 'happy-dom']);

    expect((string) $viteConfigRaw)
        ->toContain('lint:')
        ->toContain('denyWarnings: true')
        ->toContain('typeAware: true')
        ->toContain('fmt:')
        ->toContain('test:')
        ->toContain('happy-dom');

    expect($ciCheck)->toBeArray()
        ->toContain('npm run check')
        ->toContain('npm run types:check')
        ->toContain('npm run test');
})->group('T-FE-18');
