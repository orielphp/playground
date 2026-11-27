<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

/**
 * A deliberate delay on submits, so a test can observe a form while its request is in flight: a
 * transient defect (a corrected field re-painting invalid during the round trip) passes every
 * assertion that runs after the response.
 *
 * Armed on a GET (`?slow=1200`) and stored in the session, because the slow request is the form's
 * POST and its action is built by the route, so a query string cannot ride onto it. Once armed,
 * every later write in the session waits.
 *
 * The gate is an allowlist: a delay armed from a query string is a denial-of-service primitive
 * anywhere a stranger can reach it, and `isProduction()` refuses only an environment literally
 * named `production`. `local` (the visual review) and `testing` (both Pest layers) get it; nothing
 * else does.
 */
final class SlowSubmits
{
    private const SESSION_KEY = 'playground.slow_submit_ms';

    /**
     * The second window: a deferred node's follow-up is a GET, so the write delay cannot hold it.
     * Armed the same way (`?slow_load=1500`) and applied only to a request naming a loaded set,
     * which only a deferred follow-up or a partial on a page holding one sends.
     */
    private const LOAD_SESSION_KEY = 'playground.slow_load_ms';

    private const LOADED_HEADER = 'X-Oriel-Loaded';

    private const MAX_MS = 5000;

    /** @var list<string> */
    private const ENVIRONMENTS = ['local', 'testing'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment(self::ENVIRONMENTS)) {
            return $next($request);
        }

        if ($request->isMethod('GET') && $request->has('slow')) {
            $request->session()->put(
                self::SESSION_KEY,
                min(self::MAX_MS, max(0, $request->integer('slow'))),
            );
        }

        if ($request->isMethod('GET') && $request->has('slow_load')) {
            $request->session()->put(
                self::LOAD_SESSION_KEY,
                min(self::MAX_MS, max(0, $request->integer('slow_load'))),
            );
        }

        $delay = match (true) {
            ! $request->isMethod('GET') => Arr::integer($request->session()->all(), self::SESSION_KEY, 0),
            $request->headers->has(self::LOADED_HEADER) => Arr::integer($request->session()->all(), self::LOAD_SESSION_KEY, 0),
            default => 0,
        };

        if ($delay > 0) {
            usleep($delay * 1000);
        }

        return $next($request);
    }
}
