<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

it('does not use Gate::before or policy before callbacks anywhere in the application', function (): void {
    $root = dirname(__DIR__, 2);
    $directories = [
        $root.'/app',
        $root.'/bootstrap',
        $root.'/routes',
        $root.'/config',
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
            $count = count($tokens);

            for ($i = 0; $i < $count; $i++) {
                $token = $tokens[$i];

                if (! is_array($token) || $token[0] !== T_DOUBLE_COLON) {
                    continue;
                }

                $prevIndex = $i - 1;
                while ($prevIndex >= 0 && is_array($tokens[$prevIndex]) && in_array($tokens[$prevIndex][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    $prevIndex--;
                }

                $nextIndex = $i + 1;
                while ($nextIndex < $count && is_array($tokens[$nextIndex]) && in_array($tokens[$nextIndex][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    $nextIndex++;
                }

                $prevToken = $prevIndex >= 0 ? $tokens[$prevIndex] : null;
                $nextToken = $nextIndex < $count ? $tokens[$nextIndex] : null;

                if (
                    is_array($prevToken)
                    && is_array($nextToken)
                    && str_ends_with(strtolower($prevToken[1]), 'gate')
                    && strtolower($nextToken[1]) === 'before'
                ) {
                    $violations[] = str_replace($root.'/', '', $file->getPathname()).':'.$token[2];
                }
            }
        }
    }

    expect($violations)->toBeEmpty();

    foreach (glob($root.'/app/Policies/*.php') ?: [] as $policyFile) {
        $className = 'App\\Policies\\'.pathinfo($policyFile, PATHINFO_FILENAME);
        $reflection = new ReflectionClass($className);
        expect($reflection->hasMethod('before'))->toBeFalse();
    }
})->group('T-AZ-19');

it('defines explicit fillable attributes and protects privileged columns on all Eloquent models', function (): void {
    $root = dirname(__DIR__, 2);
    $forbiddenColumns = [
        'role',
        'status',
        'total_amount',
        'locked_at',
        'email_verified_at',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'paid_at',
        'cancelled_at',
        'expired_at',
        'used_at',
        'token_hash',
    ];

    $modelFiles = glob($root.'/app/Models/*.php') ?: [];
    expect($modelFiles)->not->toBeEmpty();

    foreach ($modelFiles as $modelFile) {
        $className = 'App\\Models\\'.pathinfo($modelFile, PATHINFO_FILENAME);

        if (! class_exists($className)) {
            continue;
        }

        $reflection = new ReflectionClass($className);

        if ($reflection->isAbstract() || ! $reflection->isSubclassOf(Model::class)) {
            continue;
        }

        $defaults = $reflection->getDefaultProperties();
        /** @var list<string> $guarded */
        $guarded = is_array($defaults['guarded'] ?? null) ? $defaults['guarded'] : ['*'];
        /** @var list<string> $fillable */
        $fillable = is_array($defaults['fillable'] ?? null) ? $defaults['fillable'] : [];

        foreach ($reflection->getAttributes(Fillable::class) as $attribute) {
            /** @var Fillable $instance */
            $instance = $attribute->newInstance();
            $fillable = array_merge($fillable, $instance->columns);
        }

        foreach ($reflection->getAttributes(Guarded::class) as $attribute) {
            /** @var Guarded $instance */
            $instance = $attribute->newInstance();
            $guarded = $instance->columns;
        }

        expect($guarded)->not->toBe([])
            ->and($fillable)->not->toBe([]);

        foreach ($fillable as $attribute) {
            expect(in_array($attribute, $forbiddenColumns, true))->toBeFalse()
                ->and(str_starts_with($attribute, 'is_'))->toBeFalse();
        }
    }
})->group('T-AZ-23');

it('forbids implicit Eloquent model route binding in admin and validator controllers', function (): void {
    $root = dirname(__DIR__, 2);
    $controllerDirectories = [
        $root.'/app/Http/Controllers/Admin',
        $root.'/app/Http/Controllers/Validator',
    ];

    foreach ($controllerDirectories as $directory) {
        if (! is_dir($directory)) {
            continue;
        }

        $namespaceSuffix = basename($directory);

        foreach (glob($directory.'/*.php') ?: [] as $controllerFile) {
            $className = 'App\\Http\\Controllers\\'.$namespaceSuffix.'\\'.pathinfo($controllerFile, PATHINFO_FILENAME);

            if (! class_exists($className)) {
                continue;
            }

            $reflection = new ReflectionClass($className);

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->class !== $className || str_starts_with($method->getName(), '__') && $method->getName() !== '__invoke') {
                    continue;
                }

                foreach ($method->getParameters() as $parameter) {
                    $type = $parameter->getType();

                    if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
                        expect(is_subclass_of($type->getName(), Model::class))->toBeFalse();
                        expect($type->getName() === Request::class || ! is_subclass_of($type->getName(), Model::class))->toBeTrue();
                    }
                }
            }
        }
    }
})->group('T-AZ-29');
