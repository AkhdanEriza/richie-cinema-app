<?php

declare(strict_types=1);

arch('all app files use strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('no debug helpers are used')
    ->expect(['dd', 'dump', 'var_dump'])
    ->not->toBeUsed();

arch('contracts are interfaces')
    ->expect('App\Contracts')
    ->toBeInterfaces();

arch('controllers do not access DB facade directly')
    ->expect('App\Http\Controllers')
    ->not->toUse('Illuminate\Support\Facades\DB');

arch('models do not depend on external services')
    ->expect('App\Models')
    ->not->toUse(['App\Infrastructure', 'Illuminate\Support\Facades\Mail']);

arch('custom actions are final')
    ->expect('App\Actions')
    ->toBeFinal()
    ->ignoring('App\Actions\Fortify');

arch('app does not use insecure functions')
    ->expect('App')
    ->not->toUse(['md5', 'sha1', 'rand', 'mt_rand', 'uniqid']);

arch('app does not use env helper')
    ->expect('App')
    ->not->toUse('env')
    ->group('T-CF-07');

it('only calls env() inside config files', function () {
    $root = dirname(__DIR__, 2);
    $directories = [
        $root.'/app',
        $root.'/bootstrap',
        $root.'/database',
        $root.'/resources',
        $root.'/routes',
    ];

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
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $contents = file_get_contents($file->getPathname());

            if ($contents === false) {
                continue;
            }

            $tokens = token_get_all($contents);
            $tokenCount = count($tokens);

            for ($i = 0; $i < $tokenCount; $i++) {
                $token = $tokens[$i];

                if (! is_array($token)) {
                    continue;
                }

                $isEnvToken = ($token[0] === T_STRING && strtolower($token[1]) === 'env')
                    || ($token[0] === T_NAME_FULLY_QUALIFIED && strtolower($token[1]) === '\env');

                if (! $isEnvToken) {
                    continue;
                }

                $prevIndex = $i - 1;
                while ($prevIndex >= 0 && is_array($tokens[$prevIndex]) && in_array($tokens[$prevIndex][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    $prevIndex--;
                }

                $prevToken = $prevIndex >= 0 ? $tokens[$prevIndex] : null;
                if (is_array($prevToken) && in_array($prevToken[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
                    continue;
                }

                $nextIndex = $i + 1;
                while ($nextIndex < $tokenCount && is_array($tokens[$nextIndex]) && in_array($tokens[$nextIndex][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    $nextIndex++;
                }

                if ($nextIndex < $tokenCount && $tokens[$nextIndex] === '(') {
                    $relativePath = str_replace($root.'/', '', $file->getPathname());
                    $violations[] = sprintf('%s:%d', $relativePath, $token[2]);
                }
            }

            if (str_ends_with($file->getFilename(), '.blade.php') && preg_match('/(?<![\w:>\\\\])\benv\s*\(/i', $contents) === 1) {
                $relativePath = str_replace($root.'/', '', $file->getPathname());
                $violations[] = sprintf('%s:blade', $relativePath);
            }
        }
    }

    expect($violations)->toBeEmpty();
})->group('T-CF-07');

arch('repository namespace is not used')
    ->expect('App\Repositories')
    ->not->toBeUsed();
