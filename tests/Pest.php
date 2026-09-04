<?php

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Pest\Browser\Cleanables\Inertia;
use Pest\Browser\GlobalState;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Browser tests (ADR-0009 layer 4) run under RefreshDatabase, as of the
// ADR-0035 amendment (DB5). They used to skip it, on the grounds that the Oriel
// pages under test were DB free. That stopped being true when the app started
// sharing its own unread-notifications count on every response: the count is
// what paints the nav badge, so it has to be right on every visit, and the
// pages that never touched a table now read one through the shared prop.
//
// The alternative was to swallow a QueryException in the share and report zero,
// which would hide a real outage behind a silent badge. A test environment
// without the application's own tables is the unrealistic half here, not the
// app-wide count: every real deployment has them. Files that already opted in
// (users, projects, notifications) keep working unchanged, which is also the
// evidence that the old note about an in-memory database not surviving the
// browser server was stale: the plugin's server shares this process.
//
// Three accommodations for the browser plugin's in-process server, which shares
// this test's app container and drives real HTTP requests:
//   1. Session: the phpunit array driver does not carry flash across a real
//      POST, redirect, then GET, so Oriel notifications (which ride flash)
//      would never reach the client. Use the file driver so flash survives the
//      round trip, and drop secure cookies so the session cookie is sent over
//      the plugin's http origin.
//   2. Exception handling: the plugin runs with exception handling off, so it
//      resurfaces any rendered exception (a precognition abort(204), a form
//      request's ValidationException) as a test failure. A real server renders
//      these, so bind a real exception handler for the browser suite. A plain
//      withExceptionHandling() is a no-op here (nothing stored an original), so
//      the handler is bound directly.
//   3. Inertia share flush: the plugin flushes Inertia's shared props before
//      every request. Oriel auto-shares `oriel` once from its service provider
//      boot (ADR-0007, zero host wiring), so the flush wipes it and it is never
//      re-added, leaving the redirect GET with no notification. Drop the
//      Inertia cleaner for the browser suite so the provider share survives.
//      Production never flushes shared props, so this only restores the real
//      server's behaviour. Reflection is used because the cleaner list is a
//      private static with no public opt-out.
$dropInertiaCleaner = static function (): void {
    if (! class_exists(GlobalState::class)) {
        return;
    }

    $property = new ReflectionProperty(GlobalState::class, 'cleaners');
    $property->setValue(null, array_values(array_filter(
        $property->getValue(),
        static fn (string $cleaner): bool => $cleaner !== Inertia::class,
    )));
};

pest()->extend(TestCase::class)
    ->beforeEach(function () use ($dropInertiaCleaner) {
        config([
            'session.driver' => 'file',
            'session.secure' => false,
        ]);

        $this->app->instance(
            ExceptionHandler::class,
            $this->app->make(Handler::class),
        );
        $dropInertiaCleaner();
    })
    ->use(RefreshDatabase::class)
    ->in('Browser');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Zeroes CSS animation and transition durations on a browser page, so an axe
 * pass on a freshly-opened overlay measures the settled colours rather than a
 * mid-animation frame. A reka dropdown or dialog fades in over ~100ms, and axe
 * honours the transient ancestor opacity, reading correct dark tokens as a
 * washed-out low-contrast colour if it samples that frame. Injecting this before
 * the overlay opens keeps the accessibility check on the real resting state.
 *
 * @template T
 *
 * @param  T  $page
 * @return T
 */
function withoutMotion($page)
{
    $page->script(
        "(() => { const s = document.createElement('style');"
        ." s.textContent = '*,*::before,*::after{animation-duration:0s !important;animation-delay:0s !important;transition-duration:0s !important;transition-delay:0s !important}';"
        .' document.head.appendChild(s); })()'
    );

    return $page;
}

/**
 * Whether an envelope node tree contains a node of the given type, walking
 * children and every slot region. Shared by the form envelope tests.
 *
 * @param  array<string, mixed>  $node
 */
function envelopeTreeHasType(array $node, string $type): bool
{
    if (($node['type'] ?? null) === $type) {
        return true;
    }

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            if (envelopeTreeHasType($child, $type)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The first node of `$type` whose `name` prop is `$name`.
 *
 * ADR-0076 is why this exists beside `findFirstNodeOfType()`. `Country::make()`
 * emits `type: "select"` rather than a node of its own, so "the first select on
 * the page" stopped being a unique description the moment a country field
 * appeared above another select — which is exactly how the contact form's topic
 * assertion started reading a list of 249 countries. A test that means one
 * field names it.
 *
 * @param  array<string, mixed>  $node
 * @return array<string, mixed>|null
 */
function findFirstNodeNamed(array $node, string $type, string $name): ?array
{
    if (($node['type'] ?? null) === $type && (($node['props']['name'] ?? null) === $name)) {
        return $node;
    }

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            $found = findFirstNodeNamed($child, $type, $name);

            if ($found !== null) {
                return $found;
            }
        }
    }

    return null;
}

/**
 * The first node of the given type in an envelope tree, or null.
 *
 * @param  array<string, mixed>  $node
 * @return array<string, mixed>|null
 */
function findFirstNodeOfType(array $node, string $type): ?array
{
    if (($node['type'] ?? null) === $type) {
        return $node;
    }

    $lists = [...array_values($node['slots'] ?? []), $node['children'] ?? []];

    foreach ($lists as $children) {
        foreach ($children as $child) {
            $found = findFirstNodeOfType($child, $type);

            if ($found !== null) {
                return $found;
            }
        }
    }

    return null;
}
