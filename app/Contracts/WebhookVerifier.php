<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Payments\VerifiedEvent;

interface WebhookVerifier
{
    /**
     * @param  array<string, list<string>|string|null>  $headers
     */
    public function verify(string $rawBody, array $headers): VerifiedEvent;
}
