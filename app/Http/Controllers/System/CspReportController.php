<?php

declare(strict_types=1);

namespace App\Http\Controllers\System;

use App\Actions\System\RecordCspReport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class CspReportController
{
    public function __construct(
        private readonly RecordCspReport $recordCspReport,
    ) {}

    public function __invoke(Request $request): Response
    {
        $contentLength = $request->header('Content-Length');

        if (is_string($contentLength) && ctype_digit($contentLength) && (int) $contentLength > RecordCspReport::MAX_BODY_BYTES) {
            return response()->noContent(413);
        }

        $stream = $request->getContent(true);
        $rawBody = is_resource($stream)
            ? stream_get_contents($stream, RecordCspReport::MAX_BODY_BYTES + 1)
            : $stream;

        if (! is_string($rawBody)) {
            return response()->noContent(400);
        }

        if (strlen($rawBody) > RecordCspReport::MAX_BODY_BYTES) {
            return response()->noContent(413);
        }

        if (trim($rawBody) === '') {
            return response()->noContent(400);
        }

        $decoded = json_decode($rawBody, true, 16);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            return response()->noContent(400);
        }

        $this->recordCspReport->handle($decoded, $request);

        return response()->noContent(204);
    }
}
