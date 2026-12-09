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

arch('app does not use env helper or insecure functions')
    ->expect('App')
    ->not->toUse(['env', 'md5', 'sha1', 'rand', 'mt_rand', 'uniqid']);

arch('repository namespace is not used')
    ->expect('App\Repositories')
    ->not->toBeUsed();
