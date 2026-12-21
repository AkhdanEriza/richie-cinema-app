<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhook;

use App\Actions\Payment\HandlePaymentCallback;
use App\Exceptions\WebhookVerificationException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SimulatedPaymentController extends Controller
{
    public function __invoke(Request $request, HandlePaymentCallback $handlePaymentCallback): JsonResponse
    {
        try {
            $result = $handlePaymentCallback->handle(
                rawBody: $request->getContent(),
                headers: $request->headers->all(),
                request: $request,
            );
        } catch (WebhookVerificationException $exception) {
            return response()->json(['status' => $exception->errorCode], $exception->statusCode);
        }

        return response()->json(['status' => $result->status], 200);
    }
}
