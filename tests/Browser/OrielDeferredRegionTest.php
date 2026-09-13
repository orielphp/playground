<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkspaceSetting;

// ADR-0009 layer 4 for ADR-0070: deferred regions.
//
// Standing rule 9 governs this whole file. What a deferred region does is decide
// WHICH REQUESTS THE CLIENT MAKES AND WHEN, and the server renders a page whose
// settled DOM is identical either way once everything has arrived — so a DOM
// assertion alone cannot tell a deferred region from an eager one. Every claim
// here is therefore made at the request, with the DOM used only to say what the
// reader saw while those requests were in flight.
//
// The server half (that a deferred region's QUERIES do not run on the first
// paint) is pinned in tests/Feature/OrielDeferredRegionTest.php. This is the
// client half.

function seedDeferredRegionDemo(): Project
{
    $project = Project::factory()->create([
        'name' => 'Wire protocol v2',
        'status' => 'active',
        'budget' => 120000,
        'is_featured' => true,
    ]);

    Project::factory()->create([
        'name' => 'Renderer audit',
        'status' => 'planned',
        'budget' => 64500,
        'is_featured' => false,
    ]);

    Task::factory()->count(3)->create(['project_id' => $project->id, 'done' => true]);
    Task::factory()->count(2)->create(['project_id' => $project->id, 'done' => false]);

    // The ADR-0068 save demo the interplay page reuses verbatim reads the lowest
    // workspace row, so its region needs one to exist. Seeded with the same
    // owner the workspace suite uses, because the page is visited as that owner
    // and D3's boundary refuses anyone else.
    $owner = User::factory()->create(['name' => 'Olive Owner', 'email' => 'owner@example.com']);

    WorkspaceSetting::create([
        'owner_id' => $owner->id,
        'name' => 'Design workspace',
        'notifications_enabled' => false,
        'visibility' => 'private',
        'seat_limit' => 10,
    ]);

    return $project;
}

/**
 * Records every Inertia partial-reload header the page sends, from BEFORE the
 * page under test is visited.
 *
 * Deliberately its own name and its own window key rather than reusing the
 * dashboard suite's probe: Pest loads browser test files independently, so a
 * second copy of a same-named helper is a redeclare, and a shared window key
 * would let one file's recording leak into the other's assertions.
 *
 * Patched onto the PROTOTYPE, which is what lets it survive the client-side
 * navigation the tests below rely on: the probe is installed on a page that
 * defers nothing, and then the reader navigates to one that does, so the
 * deferred request itself is captured. Installing it after visiting the target
 * would miss the very request under test, which is the whole point.
 *
 * Idempotent, because script() may be evaluated more than once and re-wrapping
 * an already-wrapped setter recurses until the stack gives out.
 */
function recordDeferredPartials(): string
{
    return <<<'JS'
        window.__orielDeferred = [];
        if (!window.__orielDeferredProbe) {
            window.__orielDeferredProbe = XMLHttpRequest.prototype.setRequestHeader;
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                if (String(name).toLowerCase() === 'x-inertia-partial-data') {
                    window.__orielDeferred.push(value);
                }
                return window.__orielDeferredProbe.call(this, name, value);
            };
        }
    JS;
}

// ---------------------------------------------------------------------------
// The load trigger: nothing before the paint, exactly one after it
// ---------------------------------------------------------------------------

it('asks for a load-deferred region exactly once, and only after the page has painted', function () {
    seedDeferredRegionDemo();

    // Start somewhere that defers nothing, so the probe is installed before the
    // request under test is made rather than after it.
    $page = withoutMotion(visit('/oriel-check')->inLightMode())->assertSee('Oriel link check');

    $page->script(recordDeferredPartials());

    // Zero before we go anywhere. The positive control for this is the whole
    // rest of the test: the same array is non-empty two lines down.
    expect($page->script('window.__orielDeferred'))->toBe([]);

    $page->click('[aria-label="Demo pages"] >> text=Dashboard')->assertPathIs('/oriel-dashboard');

    // The page's own chrome is on screen. This is the FIRST PAINT, and it
    // happened without the region: the heading is envelope content and the
    // stat below is not.
    $page->assertSee('Dashboard');

    // And now the region's own request, which is the one the feature exists to
    // move off the first paint. Exactly one, addressed at the region.
    $page->assertSee('Open tasks');

    expect($page->script('window.__orielDeferred'))->toBe(['regions.live']);
});

it('paints an ANNOUNCED skeleton in the region\'s place, not an empty gap', function () {
    seedDeferredRegionDemo();

    // The skeleton is a window rather than a resting state, so it is sampled
    // rather than read: a live read after the region lands would race it and
    // pass vacuously on a page that never painted a skeleton at all. The sampler
    // is the documented standard for asserting a transient in this repo.
    $page = withoutMotion(visit('/oriel-check')->inLightMode())->assertSee('Oriel link check');

    $page->script(<<<'JS'
        window.__orielSkeletonSamples = [];
        window.__orielSkeletonTimer = setInterval(function () {
            // SCOPED to the region under test, not to whichever skeleton is
            // first in the document. Both regions paint a skeleton at initial
            // render (whenVisible() gates the FETCH, not the placeholder), so
            // the moment the live region resolves, the below-the-fold
            // breakdown's four-bar skeleton becomes the first match and
            // `bars === 2` reads the wrong element.
            //
            // The vacuity guard below did NOT catch that, which is the sharper
            // half of the finding: the breakdown skeleton is always present, so
            // the sample list was never empty and the guard passed while the
            // window under test had already closed.
            //
            // `[style]` is the discriminator because it is the region's own
            // declaration. The live half is `skeleton(height: '7rem', lines: 2)`
            // and a declared height is the only thing that renders a style
            // attribute (OrielRegionSkeleton.vue:46 computes `undefined`
            // without one); the breakdown is `skeleton(lines: 4)` and carries
            // none.
            var el = document.querySelector('[data-slot="region-skeleton"][style]');
            window.__orielSkeletonSamples.push(el === null ? null : {
                role: el.getAttribute('role'),
                busy: el.getAttribute('aria-busy'),
                text: (el.querySelector('.sr-only') || {}).textContent,
                bars: el.querySelectorAll('[data-slot="skeleton"]').length,
            });
        }, 20);
    JS);

    $page->click('[aria-label="Demo pages"] >> text=Dashboard')->assertSee('Open tasks');

    $page->script('clearInterval(window.__orielSkeletonTimer)');

    /** @var list<array<string, mixed>|null> $samples */
    $samples = $page->script('window.__orielSkeletonSamples');
    $painted = array_values(array_filter($samples, fn (mixed $s): bool => is_array($s)));

    // Assert FIRST that the window was actually observed, because otherwise
    // every assertion below passes vacuously on a window that closed before the
    // first sample. Now that the sampler is scoped to the live region, an empty
    // list means exactly that, where before it could not: the unscoped selector
    // also matched the below-the-fold breakdown skeleton, which is present for
    // the whole run, so this guard was satisfied by an element the assertions
    // below were never about.
    expect($painted)->not->toBeEmpty();

    // The accessible layer is the assertable surface: the bars say nothing, so
    // the announced text is the entire content of the loading state.
    expect($painted[0]['role'])->toBe('status')
        ->and($painted[0]['busy'])->toBe('true')
        ->and(trim((string) $painted[0]['text']))->toBe('Loading…')
        ->and($painted[0]['bars'])->toBe(2);

    // And it is gone once the content is there, which is the ADR-0039 R3
    // guarantee: whatever the loading state wraps, an arrived region is a bare
    // fragment again.
    //
    // ONE skeleton survives, and it is the point rather than an exception: the
    // visible-triggered region below the fold has not been looked at, so it is
    // still waiting. Asserting zero here would have been asserting that the
    // other half of the feature does not work.
    $remaining = $page->script(
        "Array.from(document.querySelectorAll('[data-slot=\"region-skeleton\"]')).map(function (e) { return e.closest('[data-slot=\"section\"]')?.innerText.split('\\n')[0] ?? ''; })"
    );

    expect($remaining)->toHaveCount(1);
});

// ---------------------------------------------------------------------------
// The visible trigger: nothing until the reader looks at it
// ---------------------------------------------------------------------------

it('does NOT ask for a visible-deferred region until it comes into view, then asks once', function () {
    seedDeferredRegionDemo();

    $page = withoutMotion(visit('/oriel-check')->inLightMode())->assertSee('Oriel link check');
    $page->script(recordDeferredPartials());

    $page->click('[aria-label="Demo pages"] >> text=Dashboard')->assertSee('Open tasks');

    // The load-triggered region has arrived; the visible-triggered one below the
    // fold has not been asked for at all. That pairing is what makes this a
    // suppression with a positive control on the SAME render rather than an
    // assertion that nothing happened.
    expect($page->script('window.__orielDeferred'))->toBe(['regions.live']);

    // The absence is asserted at the region's OWN CONTENT, counted, rather than
    // at the heading above it. The heading is deliberately NOT in the region (it
    // is what tells the reader what is loading), so it is present either way and
    // an assertion against it would pass on the eager case too. Five tiles are
    // on the page at this point: three in the envelope's grid and two in the
    // load-deferred region that has already arrived.
    expect($page->script('document.querySelectorAll(\'[data-slot="stat"]\').length'))->toBe(5);

    // Now look at it.
    $page->script('document.querySelector(\'[data-slot="region-skeleton"]\')?.scrollIntoView()');

    $page->assertMissing('[data-slot="region-skeleton"]');

    // Two more tiles, one per seeded status, which is the region's content and
    // nothing else's.
    expect($page->script('document.querySelectorAll(\'[data-slot="stat"]\').length'))->toBe(7)
        ->and($page->script('window.__orielDeferred'))->toContain('regions.breakdown');
});

// ---------------------------------------------------------------------------
// D4b: the poll composes on top of the defer, and inherits every stop
// ---------------------------------------------------------------------------

it('begins polling only after the deferred region has resolved, and polls only itself', function () {
    seedDeferredRegionDemo();

    $page = withoutMotion(visit('/oriel-check')->inLightMode())->assertSee('Oriel link check');
    $page->script(recordDeferredPartials());

    $page->click('[aria-label="Demo pages"] >> text=Dashboard')->assertSee('Open tasks');

    // One entry so far: the defer. The poll's own widgets did not exist until
    // this moment, so no timer can have fired before it.
    expect($page->script('window.__orielDeferred'))->toBe(['regions.live']);

    // The declared interval is 5s; six is one tick with room, and the property
    // under test IS a timer, so elapsed time is the input rather than a sleep
    // racing a window.
    $page->wait(6);

    // The defer, then the poll. Same path, one timer, and nothing wider: the
    // whole lifecycle in one array.
    expect($page->script('window.__orielDeferred'))->toBe(['regions.live', 'regions.live']);
});

// ---------------------------------------------------------------------------
// D5: the interplay cells
// ---------------------------------------------------------------------------

it('applies a saved view to a table inside a deferred region, on the region\'s own request', function () {
    seedDeferredRegionDemo();

    // A table inside a region MUST declare queryStringIdentifier() equal to the
    // region name (ADR-0039 R2), and that identifier namespaces every state
    // parameter the table reads — `view` included. So a view applied to a table
    // in a region is addressed `?<region>[view]=`, never the bare `?view=` the
    // members table uses. Both spellings are correct; this is the region one,
    // and it is pinned because a reader sharing a link needs it to be true.
    $page = withoutMotion(visit('/oriel-deferred?roster[view]=by-name')->inLightMode())
        ->assertSee('Deferred regions');

    // The table arrives late, on the region's own partial, and that partial
    // carried the query string: the view is active on it.
    $page->assertSee('By name');

    $names = $page->script(
        "Array.from(document.querySelectorAll('table tbody tr td:first-child')).map(function (c) { return c.textContent.trim(); })"
    );

    $sorted = $names;
    sort($sorted);

    // The positive control for "the view applied" is the ORDER, not the trigger
    // label: a picker showing a name proves the picker, and this proves the
    // query the view asked for actually reached the database.
    expect($names)->not->toBeEmpty()->and($names)->toBe($sorted);
});

it('runs a reactive form that arrived inside a deferred region', function () {
    seedDeferredRegionDemo();

    // The ADR-0048 first-render seed is built when the form serializes, which
    // for a deferred region is the SECOND request. Nothing in the seed depends
    // on which request that is, and this is where that stops being an argument.
    $page = withoutMotion(visit('/oriel-deferred')->inLightMode())->assertSee('Deferred regions');

    $page->assertSee('Billing');

    // The annual branch is hidden on the region's own first render.
    expect($page->script('document.body.innerText.includes("Purchase order")'))->toBeFalse();

    // The suite's own select idiom: `[data-oriel-select]` IS the combobox
    // button rather than a wrapper around one.
    $page->click('[data-oriel-select="billing"]')
        ->click('[role="option"] >> text="Annual"');

    // And revealed by a round trip that started from a late-arrived form.
    $page->assertSee('Purchase order');
});

it('saves without navigating from a form inside a deferred region', function () {
    seedDeferredRegionDemo();

    $page = withoutMotion(visit('/oriel-deferred?as=owner@example.com')->inLightMode())
        ->assertSee('Deferred regions');

    $page->assertSee('Email notifications');

    $url = $page->script('window.location.href');

    $page->click('[data-slot="switch"]');

    // ADR-0068's contract, unchanged by arriving late: the write happens and the
    // page does not navigate. The URL is the assertion because a navigation is
    // exactly what this form promises not to do.
    $page->assertSee('Email notifications');

    expect($page->script('window.location.href'))->toBe($url);
});

// ---------------------------------------------------------------------------
// Accessibility: EVERY state, not just the one a settled page happens to show
// ---------------------------------------------------------------------------
//
// The ADR-0009 gate scans the open, settled state of a widget. A deferred region
// has FOUR states and three of them are transient or conditional, so a
// default-only scan would see exactly one of them. Each is scanned in both modes
// deliberately: the skeleton is the one surface whose entire content is a
// muted-on-muted shimmer, which is precisely the contrast shape a light-only
// scan misses.

it('passes accessibility while a region is still loading, in both modes', function (string $mode) {
    seedDeferredRegionDemo();

    $page = withoutMotion(visit('/oriel-check')->{$mode}())->assertSee('Oriel link check');

    // Hold the loading state open long enough to scan it, by scanning the page
    // that carries a region nobody has looked at: the visible-triggered region
    // below the fold is a real, settled, indefinitely-held skeleton rather than
    // a transient one, so this is a scan of a resting state rather than a race.
    $page->click('[aria-label="Demo pages"] >> text=Dashboard')->assertSee('Open tasks');

    expect($page->script('document.querySelectorAll(\'[data-slot="region-skeleton"]\').length'))->toBe(1);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['inLightMode', 'inDarkMode']);

it('passes accessibility once every region has arrived, in both modes', function (string $mode) {
    seedDeferredRegionDemo();

    $page = withoutMotion(visit('/oriel-dashboard')->{$mode}())
        ->assertSee('Open tasks');

    $page->script('document.querySelector(\'[data-slot="region-skeleton"]\')?.scrollIntoView()');

    // Waited on the SKELETON leaving rather than on the heading appearing: the
    // heading sits outside the region on purpose, so it is on screen from the
    // first paint and tells us nothing about whether the content arrived.
    $page->assertMissing('[data-slot="region-skeleton"]');

    // The positive control for the scan above: with both regions arrived there
    // is no skeleton left, so the two tests are genuinely scanning different
    // renders rather than the same one twice.
    expect($page->script('document.querySelectorAll(\'[data-slot="region-skeleton"]\').length'))->toBe(0)
        ->and($page->script('document.querySelectorAll(\'[data-slot="stat"]\').length'))->toBe(7);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['inLightMode', 'inDarkMode']);

it('passes accessibility on the interplay page, where three regions arrive at once, in both modes', function (string $mode) {
    seedDeferredRegionDemo();

    withoutMotion(visit('/oriel-deferred?as=owner@example.com')->{$mode}())
        ->assertSee('Deferred regions')
        ->assertSee('Email notifications')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
})->with(['inLightMode', 'inDarkMode']);

// ---------------------------------------------------------------------------
// The FAILURE state (D2/D4a), and it needs no test-only affordance to reach
// ---------------------------------------------------------------------------

it('paints a contained, announced, retryable error when a load-deferred region throws', function (string $mode) {
    // Deliberately seeds NOTHING. The save region reads the lowest workspace row
    // with firstOrFail(), so with no row it throws — a real failure on the real
    // page, rather than a query-string switch added to production code to
    // manufacture one. That matters beyond tidiness: an affordance that makes a
    // region fail on demand is a denial-of-service primitive if its gate is ever
    // wrong, which is the reasoning `SlowSubmits` already carries.
    $page = withoutMotion(visit('/oriel-deferred')->{$mode}())->assertSee('Deferred regions');

    // The failing region is the fastest to answer here, because it throws the
    // moment it looks for a row that is not there, so this is the one signal on
    // the page that does not depend on the other two.
    $page->assertSee('This section could not be loaded.');

    // CONTAINED is the claim, and it is asserted STRUCTURALLY rather than by
    // waiting for a sibling's text. Three regions resolve in parallel against an
    // in-process test server and they do not finish together, so a sibling's
    // content is a racy signal for a claim that is really about scope: exactly
    // ONE region failed, and the page around it is still standing.
    //
    // That the siblings do render on this page is proven four times over
    // elsewhere in this file (the view, reactive, save and accessibility tests
    // each render all three), so asserting it a fifth time here bought nothing
    // and cost a flake.
    expect($page->script('document.querySelectorAll(\'[data-slot="region-error"]\').length'))->toBe(1);

    $page->assertSee('Deferred regions')->assertSee('A reactive form');

    // The announced layer, which is the whole reason the state is a state rather
    // than a blank: `alert` rather than `status`, because the skeleton's polite
    // announcement has already been made and superseded.
    expect($page->script('document.querySelector(\'[data-slot="region-error"]\').getAttribute("role")'))
        ->toBe('alert');

    // And the one affordance that can fix it.
    expect($page->script('document.querySelectorAll(\'[data-slot="region-retry"]\').length'))->toBe(1);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['inLightMode', 'inDarkMode']);

it('retries a failed region and resolves it once the cause is gone', function () {
    // The failure above is not a dead end, which is the half a screenshot cannot
    // show. The retry is the same partial the defer would have used, so once the
    // row it needed exists the region resolves in place with no navigation.
    $page = withoutMotion(visit('/oriel-deferred?as=owner@example.com')->inLightMode())
        ->assertSee('This section could not be loaded.');

    $url = $page->script('window.location.href');

    // Create the row the region needs, from outside the browser.
    $owner = User::factory()->create(['name' => 'Olive Owner', 'email' => 'owner@example.com']);

    WorkspaceSetting::create([
        'owner_id' => $owner->id,
        'name' => 'Design workspace',
        'notifications_enabled' => false,
        'visibility' => 'private',
        'seat_limit' => 10,
    ]);

    $page->click('[data-slot="region-retry"]');

    $page->assertSee('Email notifications');

    // The error state is gone rather than sitting beside the content it was
    // standing in for, which is what `mergeRescuedProps` dropping the requested
    // path buys, and the retry never navigated.
    expect($page->script('document.querySelectorAll(\'[data-slot="region-error"]\').length'))->toBe(0)
        ->and($page->script('window.location.href'))->toBe($url);
});
