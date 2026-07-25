<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * An endpoint that fails on purpose, for the ADR-0035 Part B demo.
 *
 * Oriel has three requests that are not Inertia visits: a modal's prefill fetch,
 * an async options fetch, and an inline cell edit. Each of them used to catch
 * every failure into one branch, so an expired session was indistinguishable
 * from an empty result. Demonstrating the fix needs endpoints that actually
 * return those statuses, and the testing environment cannot produce a real 419
 * (Laravel disables CSRF verification there, which is standing rule 6), so the
 * demo asks for the status it wants instead of trying to provoke it.
 *
 * The 401 is the honest shape for a read: Inertia's client sends
 * X-Requested-With, so Laravel answers an unauthenticated read with JSON rather
 * than redirecting to a login page. The 429 carries Retry-After exactly as
 * Laravel's own throttle middleware does, which is what the options fetch backs
 * off against.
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
