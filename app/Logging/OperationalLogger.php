<?php

declare(strict_types=1);

namespace App\Logging;

use App\Enums\OperationalEvent;
use Illuminate\Support\Facades\Log;

final class OperationalLogger
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function record(OperationalEvent $event, array $context = []): void
    {
        $logger = $event->channel() === 'security'
            ? Log::channel('security')
            : Log::channel();

        $logger->log($event->level(), $event->value, $context);
    }
}
