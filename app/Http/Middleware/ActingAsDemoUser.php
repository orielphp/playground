<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A demo-only viewer, so the per-record authorization boundary has someone to authorize. The
 * `oriel-*` pages are open to guests (signing in is optional), and real auth on one page would make
 * the browser suite log in.
 *
 * The reader is chosen with `?as=owner@example.com` and remembered in the session for the writes
 * that follow, armed from a GET as in `SlowSubmits`, because a form's action is built by a route
 * and a query string cannot ride onto the POST.
 *
 * The gate is an allowlist: impersonation from a query string is an authentication bypass anywhere
 * a stranger can reach it, and `isProduction()` refuses only an environment literally named
 * `production`. `local` (the visual review and live verification) and `testing` (both Pest layers)
 * get it; nothing else does.
 *
 * It never logs anyone in: `Auth::setUser()` sets the resolver for this request only, so no
 * session is authenticated.
 */
final class ActingAsDemoUser
{
    private const SESSION_KEY = 'playground.acting_as';

    /** @var list<string> */
    private const ENVIRONMENTS = ['local', 'testing'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment(self::ENVIRONMENTS)) {
            return $next($request);
        }

        if ($request->isMethod('GET') && $request->has('as')) {
            $email = $request->string('as')->toString();

            // An empty value clears it, which is how the signed-out path (the fail-closed case) is
            // reachable from a browser.
            $email === ''
                ? $request->session()->forget(self::SESSION_KEY)
                : $request->session()->put(self::SESSION_KEY, $email);
        }

        $email = $request->session()->get(self::SESSION_KEY);

        if (is_string($email) && $email !== '' && Auth::user() === null) {
            $user = User::query()->where('email', $email)->first();

            if ($user !== null) {
                Auth::setUser($user);
            }
        }

        return $next($request);
    }
}
