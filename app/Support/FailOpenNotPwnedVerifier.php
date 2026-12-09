<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Stringable;
use Illuminate\Validation\NotPwnedVerifier;
use Throwable;

final class FailOpenNotPwnedVerifier extends NotPwnedVerifier
{
    public function __construct(HttpFactory $factory, ?int $timeout = 3)
    {
        parent::__construct($factory, $timeout ?? 3);
    }

    /**
     * @param  string  $hashPrefix
     * @return Collection<int, string>
     */
    protected function search($hashPrefix)
    {
        try {
            $response = $this->factory->withHeaders([
                'Add-Padding' => 'true',
            ])->timeout($this->timeout)->get(
                'https://api.pwnedpasswords.com/range/'.$hashPrefix,
            );
        } catch (Throwable $exception) {
            Log::warning('Uncompromised password check unavailable; failing open.', [
                'exception' => $exception::class,
            ]);

            return collect();
        }

        if (! $response->successful()) {
            Log::warning('Uncompromised password check returned error status; failing open.', [
                'status' => $response->status(),
            ]);

            return collect();
        }

        /** @var Collection<int, string> $lines */
        $lines = (new Stringable($response->body()))
            ->trim()
            ->explode("\n")
            ->filter(static fn (string $line): bool => str_contains($line, ':'))
            ->values();

        return $lines;
    }
}
