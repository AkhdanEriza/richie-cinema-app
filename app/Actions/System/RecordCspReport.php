<?php

declare(strict_types=1);

namespace App\Actions\System;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class RecordCspReport
{
    public const MAX_BODY_BYTES = 8192;

    /**
     * @param  array<mixed>  $payload
     */
    public function handle(array $payload, Request $request): void
    {
        $report = $this->extractReport($payload);

        if ($report === []) {
            return;
        }

        $context = [
            'ip' => $request->ip(),
        ];

        $uriFields = [
            'document_uri' => ['document-uri', 'documentURL'],
            'blocked_uri' => ['blocked-uri', 'blockedURL'],
            'source_file' => ['source-file', 'sourceFile'],
        ];

        foreach ($uriFields as $targetKey => $sourceKeys) {
            $sanitized = $this->sanitizeUri($this->firstString($report, $sourceKeys), 512);

            if ($sanitized !== null) {
                $context[$targetKey] = $sanitized;
            }
        }

        $stringFields = [
            'violated_directive' => ['violated-directive', 'violatedDirective'],
            'effective_directive' => ['effective-directive', 'effectiveDirective'],
            'disposition' => ['disposition'],
        ];

        foreach ($stringFields as $targetKey => $sourceKeys) {
            $value = $this->truncateString($this->firstString($report, $sourceKeys), 256);

            if ($value !== null) {
                $context[$targetKey] = $value;
            }
        }

        $intFields = [
            'status_code' => ['status-code', 'statusCode'],
            'line_number' => ['line-number', 'lineNumber'],
            'column_number' => ['column-number', 'columnNumber'],
        ];

        foreach ($intFields as $targetKey => $sourceKeys) {
            $value = $this->firstInt($report, $sourceKeys);

            if ($value !== null) {
                $context[$targetKey] = $value;
            }
        }

        Log::channel('security')->warning('security.csp_violation', $context);
    }

    /**
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    private function extractReport(array $payload): array
    {
        if (is_array($payload['csp-report'] ?? null)) {
            return $payload['csp-report'];
        }

        if (is_array($payload['body'] ?? null)) {
            return $payload['body'];
        }

        $first = $payload[0] ?? null;

        if (is_array($first) && is_array($first['body'] ?? null)) {
            return $first['body'];
        }

        return [];
    }

    /**
     * @param  array<mixed>  $report
     * @param  list<string>  $keys
     */
    private function firstString(array $report, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $report[$key] ?? null;

            if (is_string($value)) {
                $trimmed = trim($value);

                if ($trimmed !== '') {
                    return $trimmed;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<mixed>  $report
     * @param  list<string>  $keys
     */
    private function firstInt(array $report, array $keys): ?int
    {
        foreach ($keys as $key) {
            $value = $report[$key] ?? null;

            if (is_int($value)) {
                return $value;
            }

            if (is_string($value) && ctype_digit($value)) {
                return (int) $value;
            }
        }

        return null;
    }

    private function sanitizeUri(?string $uri, int $limit): ?string
    {
        if ($uri === null) {
            return null;
        }

        $withoutFragment = explode('#', $uri, 2)[0];
        $withoutQuery = explode('?', $withoutFragment, 2)[0];

        return $this->truncateString($withoutQuery, $limit);
    }

    private function truncateString(?string $value, int $limit): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        return mb_substr($trimmed, 0, $limit);
    }
}
