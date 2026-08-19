<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A demo-only viewer, so the ADR-0068 authorization boundary has someone to
 * authorize.
 *
 * Every `oriel-*` page in this playground is deliberately public: they have no
 * auth user, and `resources/js/app.ts` switches them onto the `null` layout for
 * exactly that reason. A per-record authorization demo needs a reader with an
 * identity, and adding real auth to one page would mean teaching the whole
 * browser suite to log in.
 *
 * So the reader is CHOSEN, `?as=owner@example.com`, and remembered in the session
 * for the writes that follow. The arming-from-a-GET shape is not a shortcut: it is
 * the same one `SlowSubmits` uses, and for the same reason, because a form's
 * action is built by a route rather than from the URL being viewed, so a query
 * string cannot ride onto the POST.
 *
 * THE GATE IS AN ALLOWLIST, and here that matters even more than it does for the
 * delay. Impersonation reachable from a query string is an authentication bypass
 * anywhere a stranger can reach it, and `isProduction()` only ever refuses the one
 * environment literally named `production`, so a staging box, a demo box or a
 * review app would each have carried it. The two environments named are the two
 * that need it: `local` is what Herd serves for the rule 3 visual review and the
 * rule 6 live verification, and `testing` is what both Pest layers run under.
 * Anything else, named or unnamed, gets no viewer and no arming.
 *
 * It also NEVER logs anyone in. `Auth::setUser()` sets the resolver for this one
 * request only, so nothing is persisted, no session is authenticated, and the
 * middleware cannot be used to acquire a session it did not already have.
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

            // An empty value CLEARS it, which is how the signed-out path (and the
            // fail-closed half of D3) is reachable from a browser at all.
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
