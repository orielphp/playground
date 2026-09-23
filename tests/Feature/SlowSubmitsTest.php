<?php

declare(strict_types=1);

use App\Http\Middleware\SlowSubmits;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Symfony\Component\HttpFoundation\Response;

// The gate on the delay utility this suite arms from a query string. A delay a
// stranger can arm is a denial-of-service primitive, so the environments that
// may arm it are an allowlist and the refusal is pinned rather than assumed.

function slowRequest(string $method, string $uri): Request
{
    $request = Request::create($uri, $method);
    $request->setLaravelSession(new Store('slow-submits-test', new ArraySessionHandler(60)));

    return $request;
}

/** Milliseconds the middleware spent before handing off. */
function elapsedThrough(Request $request): float
{
    $started = hrtime(true);

    new SlowSubmits()->handle($request, fn (): Response => new Response);

    return (hrtime(true) - $started) / 1_000_000;
}

it('arms from a GET and delays the write requests that follow, under a listed environment', function () {
    app()->detectEnvironment(fn (): string => 'testing');

    $arming = slowRequest('GET', '/anything?slow=120');

    expect(elapsedThrough($arming))->toBeLessThan(60.0);

    $write = slowRequest('POST', '/anything');
    $write->setLaravelSession($arming->session());

    expect(elapsedThrough($write))->toBeGreaterThanOrEqual(100.0);
});

it('arms a second window that holds only a request naming a loaded set (ADR-0099)', function () {
    app()->detectEnvironment(fn (): string => 'testing');

    $arming = slowRequest('GET', '/anything?slow_load=120');

    expect(elapsedThrough($arming))->toBeLessThan(60.0);

    $followUp = slowRequest('GET', '/anything');
    $followUp->headers->set('X-Oriel-Loaded', 'projects');
    $followUp->setLaravelSession($arming->session());

    // The positive control: the same session, the same GET, without the header.
    $plain = slowRequest('GET', '/anything');
    $plain->setLaravelSession($arming->session());

    expect(elapsedThrough($followUp))->toBeGreaterThanOrEqual(100.0)
        ->and(elapsedThrough($plain))->toBeLessThan(60.0);
});

it('refuses to arm at all under an environment that is not on the list', function () {
    app()->detectEnvironment(fn (): string => 'staging');

    $arming = slowRequest('GET', '/anything?slow=400');

    elapsedThrough($arming);

    // Nothing was stored, so nothing can be waited on later. Asserting the
    // absent delay alone would pass just as happily on a middleware that armed
    // correctly and then declined to sleep, which is a narrower fix than the one
    // this gate is for.
    expect($arming->session()->all())->toBe([]);

    $write = slowRequest('POST', '/anything');
    $write->setLaravelSession($arming->session());

    expect(elapsedThrough($write))->toBeLessThan(60.0);
});

it('refuses to honour a delay an earlier environment armed, once the environment is not listed', function () {
    app()->detectEnvironment(fn (): string => 'production');

    $write = slowRequest('POST', '/anything');
    $write->session()->put('playground.slow_submit_ms', 400);

    expect(elapsedThrough($write))->toBeLessThan(60.0);
});

it('caps the delay it will accept', function () {
    app()->detectEnvironment(fn (): string => 'testing');

    $arming = slowRequest('GET', '/anything?slow=999999');

    elapsedThrough($arming);

    expect($arming->session()->get('playground.slow_submit_ms'))->toBe(5000);
});
