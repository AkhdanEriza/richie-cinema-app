<?php

declare(strict_types=1);

namespace App\Contracts;

interface QrRenderer
{
    public function renderSvg(string $payload): string;
}
