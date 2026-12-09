<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;

it('enables strict model protections outside production', function () {
    expect(Model::preventsLazyLoading())->toBeTrue()
        ->and(Model::preventsSilentlyDiscardingAttributes())->toBeTrue()
        ->and(Model::preventsAccessingMissingAttributes())->toBeTrue();
});
