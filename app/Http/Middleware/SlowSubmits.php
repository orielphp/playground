<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A deliberate delay on submits, so a test can observe the state a form is in
 * WHILE its request is in flight rather than only after it lands.
 *
 * The ADR-0043 amendment-4 defect was a transient: a corrected field re-painted
 * its invalid treatment for the duration of the round trip and cleared when the
 * response arrived, so every assertion that ran after the response passed on the
 * live defect. Asserting the window itself needs the window to be wide enough to
 * assert in, and rule 11 makes the window the property under test.
 *
 * The delay is armed on a GET (`?slow=1200`) and stored in the session, because
 * the thing that has to be slow is the POST the FORM makes, and a form's action
 * is built by the resource route rather than from the current URL, so a query
 * string cannot be carried onto it. Armed once, every subsequent write request
 * in that session waits.
 *
 * The gate is an ALLOWLIST, not a denylist, and the difference is the whole of
 * its safety. A delay armed from a query string is a denial-of-service
 * primitive anywhere a stranger can reach it, and `isProduction()` only ever
 * refuses the one environment literally named `production`, so a staging box, a
 * demo box or a review app would each have carried it. The two environments
 * named here are the two that observe it: `local` is what Herd serves for the
 * rule 3 visual review, and `testing` is what both Pest layers run under.
 * Anything else, named or unnamed, gets no delay and no arming.
 */
final class SlowSubmits
{
    private const SESSION_KEY = 'playground.slow_submit_ms';

    /**
     * The second window (ADR-0099): a deferred node's follow-up is a GET, so the
     * write delay above cannot hold it. Armed the same way (`?slow_load=1500`)
     * and applied only to a request naming a loaded set, which only a deferred
     * node's follow-up or a partial on a page holding one ever sends.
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
            ! $request->isMethod('GET') => (int) $request->session()->get(self::SESSION_KEY, 0),
            $request->headers->has(self::LOADED_HEADER) => (int) $request->session()->get(self::LOAD_SESSION_KEY, 0),
            default => 0,
        };

        if ($delay > 0) {
            usleep($delay * 1000);
        }

        return $next($request);
    }
}
