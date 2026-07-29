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
 * Never active in production: a delay control reachable from a query string is
 * a denial-of-service primitive anywhere a stranger can reach it.
 */
final class SlowSubmits
{
    private const SESSION_KEY = 'playground.slow_submit_ms';

    private const MAX_MS = 5000;

    public function handle(Request $request, Closure $next): Response
    {
        if (app()->isProduction()) {
            return $next($request);
        }

        if ($request->isMethod('GET') && $request->has('slow')) {
            $request->session()->put(
                self::SESSION_KEY,
                min(self::MAX_MS, max(0, $request->integer('slow'))),
            );
        }

        $delay = $request->isMethod('GET') ? 0 : (int) $request->session()->get(self::SESSION_KEY, 0);

        if ($delay > 0) {
            usleep($delay * 1000);
        }

        return $next($request);
    }
}
