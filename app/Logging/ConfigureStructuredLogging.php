<?php

declare(strict_types=1);

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\Handler\FormattableHandlerInterface;
use Monolog\Logger as MonologLogger;

final class ConfigureStructuredLogging
{
    public function __construct(
        private readonly StructuredJsonFormatter $formatter,
        private readonly EnrichLogContextProcessor $enrichProcessor,
        private readonly RedactSensitiveDataProcessor $redactProcessor,
    ) {}

    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if (! $monolog instanceof MonologLogger) {
            return;
        }

        foreach ($monolog->getHandlers() as $handler) {
            if ($handler instanceof FormattableHandlerInterface) {
                $handler->setFormatter($this->formatter);
            }
        }

        // Monolog pushes processors to the front; LogManager appends ContextLogProcessor afterward.
        $monolog->pushProcessor($this->redactProcessor);
        $monolog->pushProcessor($this->enrichProcessor);
    }
}
