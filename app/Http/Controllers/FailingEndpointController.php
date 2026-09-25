<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * An endpoint that fails on purpose, for the non-visit failure demo. The testing environment
 * cannot produce a real 419 (CSRF is disabled there), so the demo asks for the status it wants.
 *
 * The 401 is the honest shape for a read: Inertia's client sends X-Requested-With, so Laravel
 * answers an unauthenticated read with JSON. The 429 carries Retry-After as Laravel's throttle
 * middleware does.
 */
class FailingEndpointController extends Controller
{
    public function __invoke(string $status): JsonResponse
    {
        $code = (int) $status;

        $body = match ($code) {
            401 => ['message' => 'Unauthenticated.'],
            429 => ['message' => 'Too Many Attempts.'],
            default => ['message' => 'Server Error.'],
        };

        $headers = $code === 429 ? ['Retry-After' => '30'] : [];

        return response()->json($body, $code, $headers);
    }
}
