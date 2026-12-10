<?php

declare(strict_types=1);

namespace App\Logging;

use DateTimeZone;
use Monolog\Formatter\JsonFormatter;
use Monolog\LogRecord;
use stdClass;
use Throwable;

final class StructuredJsonFormatter extends JsonFormatter
{
    /**
     * @var list<string>
     */
    private const PROMOTED_KEYS = [
        'request_id',
        'user_ulid',
        'role',
        'cinema_id',
        'route',
        'method',
        'status',
        'duration_ms',
        'ip',
    ];

    public function __construct(
        private readonly LogRedactor $redactor = new LogRedactor,
    ) {
        parent::__construct(
            batchMode: self::BATCH_MODE_NEWLINES,
            appendNewline: true,
            ignoreEmptyContextAndExtra: false,
            includeStacktraces: true,
        );
    }

    /**
     * @return array<array<mixed>|bool|float|int|stdClass|string|null>
     */
    protected function normalizeRecord(LogRecord $record): array
    {
        $promoted = [];
        $remaining = [];

        foreach ($record->extra as $key => $value) {
            if (is_string($key) && in_array($key, self::PROMOTED_KEYS, true)) {
                $promoted[$key] = $value;

                continue;
            }

            $remaining[$key] = $value;
        }

        foreach ($record->context as $key => $value) {
            if (is_string($key) && in_array($key, self::PROMOTED_KEYS, true)) {
                $promoted[$key] = $value;

                continue;
            }

            $remaining[$key] = $value;
        }

        $utcTimestamp = $record->datetime
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s.u\Z');

        $requestId = $promoted['request_id'] ?? null;

        /** @var array<array<mixed>|bool|float|int|stdClass|string|null> $payload */
        $payload = [
            'timestamp' => $utcTimestamp,
            'level' => strtolower($record->level->getName()),
            'channel' => $record->channel === 'security' ? 'security' : 'app',
            'message' => $this->redactor->redactString($record->message),
            'request_id' => is_string($requestId) && $requestId !== '' ? $requestId : null,
        ];

        foreach (self::PROMOTED_KEYS as $key) {
            if ($key === 'request_id') {
                continue;
            }

            if (array_key_exists($key, $promoted) && $promoted[$key] !== null && $promoted[$key] !== '') {
                $normalizedValue = $this->normalize($promoted[$key]);

                if (is_scalar($normalizedValue) || is_array($normalizedValue)) {
                    $payload[$key] = is_string($normalizedValue)
                        ? $this->redactor->redactString($normalizedValue, allowOpaqueId: str_ends_with($key, '_ulid'))
                        : $normalizedValue;
                }
            }
        }

        $payload['context'] = $this->formatContext($remaining);

        return $payload;
    }

    /**
     * @param  array<array-key, mixed>  $remaining
     * @return array<mixed>|stdClass
     */
    private function formatContext(array $remaining): array|stdClass
    {
        if ($remaining === []) {
            return new stdClass;
        }

        $normalized = [];

        foreach ($remaining as $key => $value) {
            $stringKey = is_string($key) ? $key : null;

            if ($stringKey !== null && $this->redactor->shouldRedactKey($stringKey)) {
                $normalized[$key] = LogRedactor::REDACTED;

                continue;
            }

            if ($value instanceof Throwable) {
                $normalizedException = $this->normalizeException($value);
                $normalized[$key] = $this->redactor->redactNormalizedException($normalizedException);

                continue;
            }

            $normalizedValue = $this->normalize($value);

            if (is_array($normalizedValue)) {
                $normalized[$key] = $this->redactor->redactArray($normalizedValue);

                continue;
            }

            if (is_string($normalizedValue)) {
                $allowOpaqueId = $stringKey !== null && $this->redactor->isSafeIdentifier($stringKey);
                $normalized[$key] = $this->redactor->redactString($normalizedValue, allowOpaqueId: $allowOpaqueId);

                continue;
            }

            $normalized[$key] = $normalizedValue;
        }

        return $normalized;
    }
}
