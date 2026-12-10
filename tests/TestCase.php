<?php

declare(strict_types=1);

namespace Tests;

use App\Support\FailOpenNotPwnedVerifier;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Features;
use Throwable;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        try {
            RateLimiter::clear('global:global|127.0.0.1');
        } catch (Throwable) {
            // Ignore when a test replaces the rate limiter store or Redis is intentionally unavailable.
        }

        $this->app->bind(UncompromisedVerifier::class, fn (): UncompromisedVerifier => new class implements UncompromisedVerifier
        {
            /**
             * @param  array<string, mixed>  $data
             */
            public function verify($data): bool
            {
                return true;
            }
        });
    }

    protected function useRealUncompromisedVerifier(): void
    {
        $this->app->bind(
            UncompromisedVerifier::class,
            fn ($app): FailOpenNotPwnedVerifier => new FailOpenNotPwnedVerifier(
                $app->make(HttpFactory::class),
                3,
            ),
        );
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
