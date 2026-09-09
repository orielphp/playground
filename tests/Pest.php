<?php

use App\Support\AxeGateRecorder;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Pest\Browser\Cleanables\Inertia;
use Pest\Browser\Enums\ColorScheme;
use Pest\Browser\GlobalState;
use Pest\Browser\Playwright\Playwright;
use Tests\Support\AxeIncompleteGate;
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

// The browser suite's second mode. A page-level `->inDarkMode()` sets a per-page
// `colorScheme` option that overrides this default, so tests that already choose
// a theme keep it and every other test flips. That makes `ORIEL_AXE_MODE=dark`
// a whole-suite dark pass rather than a partial one, which is what the axe gate
// needs: a needs-review contrast finding exists in one theme and not the other.
// One ledger per run: the collector appends, so without this a run would read
// the last one's findings too.
AxeGateRecorder::reset();

if (env('ORIEL_AXE_MODE') === 'dark') {
    Playwright::setColorScheme(ColorScheme::DARK);
}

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
    // THE NEEDS-REVIEW GATE. The page-side recorder in `app.blade.php` posts
    // every axe run to the collector; this is where the suite reads it back and
    // decides. Keeping the verdict here rather than in the page is the point:
    // the page reports, the suite judges. It also means no call site changes —
    // all 228 `assertNoAccessibilityIssues()` calls, the hand-rolled scan inside
    // `assertOpenOverlayAccessible()`, and every assertion written after today
    // are gated by this without being edited.
    //
    // Findings are attributed to the test that reached the state, because a
    // needs-review finding on an open modal is only reproducible by whatever
    // opened it. The marker closes each test's window.
    ->afterEach(function (): void {
        $path = AxeGateRecorder::path();

        if (! is_file($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $unexcused = AxeIncompleteGate::unexcused(
            AxeIncompleteGate::read($path, AxeGateRecorder::cursor()),
        );

        file_put_contents($path, json_encode([
            'marker' => 'test',
            'name' => $this->name(),
            'pid' => getmypid(),
        ], JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND | LOCK_EX);

        AxeGateRecorder::advance(count($lines) + 1);

        expect($unexcused)->toBeEmpty(
            "axe raised needs-review findings no documented exception covers.\n\n"
            .implode("\n\n", $unexcused)
            ."\n\nEither this is a real defect, or it needs an entry in "
            .'Tests\\Support\\AxeIncompleteGate::exceptions() naming the mechanism and a falsifier.',
        );
    })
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
 * Axe over a page whose OPEN overlay has suppressed the rest of the document,
 * which `assertNoAccessibilityIssues()` cannot scan.
 *
 * THE MECHANISM (measured 2026-09-08, reka-ui 2.10.1, axe-core 4.10.3).
 * `SelectContentImpl` calls the shared `useHideOthers(content)`, which delegates
 * to the `aria-hidden` package's `hideOthers()` — the variant that writes
 * `aria-hidden="true"` and nothing else, where its sibling `suppressOthers()`
 * would prefer `inert`. So every element outside the open listbox is hidden from
 * assistive tech while staying in the tab order, and axe's `aria-hidden-focus`
 * (serious) fails on whatever focusable chrome sits underneath: on `/oriel-form`
 * that is 17 nodes, the host nav anchors, the global-search input, the
 * appearance toggle and `<main>`. The failing check is `focusable-not-tabbable`,
 * and it fails rather than passing because axe's `isModalOpen()` heuristic looks
 * for `dialog, [role=dialog], [aria-modal=true]` and a listbox is none of them.
 *
 * WHY EXCLUDING IT IS HONEST RATHER THAN A CONCESSION. The finding is a false
 * positive here: `SelectContentImpl` calls `preventDefault()` on Tab
 * unconditionally, so no user reaches the suppressed region by keyboard, and the
 * region is `aria-hidden`, so no screen-reader rotor reaches it either. That is
 * measured, not assumed — the two assertions below re-measure it on every call,
 * so this helper fails loudly if the premise ever stops holding. axe's own
 * maintainers describe this as a recurring rule-heuristic gap across widget
 * libraries rather than an authoring bug (axe-core #1482, #3430, #4832), and the
 * upstream fix is pending as reka-ui #2922 / PR #2923.
 *
 * THE EXCLUSION IS KEYED ON REKA'S OWN MARKER, not on the rule id, so its scope
 * is the defect's own footprint and cannot outlive it. `hideOthers()` stamps
 * `data-aria-hidden="true"` on exactly what it suppressed; `suppressOthers()`
 * stamps `data-inert-ed` instead. So when upstream lands, this exclusion matches
 * nothing, the whole page is scanned again, and no test here needs editing.
 * Every other rule stays enabled everywhere, and the suppressed region itself is
 * scanned by each surface's own closed-state test.
 *
 * @template T
 *
 * @param  T  $page
 * @param  string  $overlay  the open overlay that must keep focus
 * @return T
 */
function assertOpenOverlayAccessible($page, string $overlay = '[role="listbox"]')
{
    // POSITIVE CONTROL 1: the suppression must be live. Without this the
    // exclusion below would pass just as happily on a page where reka never
    // suppressed anything, which is the vacuous green this helper must not be.
    $suppressed = $page->script('document.querySelectorAll(\'[data-aria-hidden="true"]\').length');

    expect($suppressed)->toBeGreaterThan(
        0,
        'assertOpenOverlayAccessible() found no [data-aria-hidden="true"] elements, so reka suppressed nothing and there is no '
        .'false positive to exclude. Scan this surface with the ordinary assertNoAccessibilityIssues() instead.',
    );

    // POSITIVE CONTROL 2: a REAL Tab press must not carry focus out of the open
    // overlay. This is the whole reason the violation is a false positive, so it
    // is asserted rather than cited. If reka ever stops blocking Tab, this fails
    // and the exclusion below stops being defensible.
    $page->keys($overlay, ['Tab']);

    $escaped = $page->script(
        '(() => { const a = document.activeElement;'
        ." return !!(a && a.closest && a.closest('[aria-hidden=\"true\"]')); })()"
    );

    expect($escaped)->toBeFalse(
        'A real Tab press carried focus INTO the aria-hidden region while the overlay was open. The aria-hidden-focus finding is '
        .'then a true positive on this surface and must not be excluded.',
    );

    // The scan itself: every rule, everywhere except the subtree reka
    // suppressed. Mirrors assertNoAccessibilityIssues()'s own severity floor of
    // critical plus serious (its default $level of 1).
    //
    // This reads `violations` only, and that is no longer the whole gate. The
    // page-side recorder wraps `window.axe.run`, so THIS call is recorded like
    // any other and its needs-review findings are judged by the afterEach hook
    // above against Tests\Support\AxeIncompleteGate. Until 2026-09-09 they were
    // discarded here exactly as they were everywhere else.
    $violations = $page->script(<<<'JS'
async () => {
  const result = await window.axe.run({ exclude: [['[data-aria-hidden="true"]']] });

  return result.violations
    .filter((violation) => violation.impact === 'critical' || violation.impact === 'serious')
    .map((violation) => violation.impact + ' ' + violation.id + ': ' + violation.help
      + ' [' + violation.nodes.map((node) => node.target.join(' ')).join(', ') + ']');
}
JS);

    expect($violations)->toBeEmpty(
        "Accessibility issues outside the suppressed region:\n".implode("\n", (array) $violations),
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
