<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

// Deferred loading without a region.
//
// A deferred node decides which requests the client makes and when, and once everything has
// arrived the settled DOM is the same as an eager page's, so every load-bearing claim is made at
// the request: the partial each follow-up names, the loaded set it carries, and how many there
// are. The DOM is used for what the reader sees while those requests are in flight, which is the
// loader window, held open by SlowSubmits' `slow_load` arm.
//
// The server half (no rows and no table SQL on the first paint) is pinned in
// tests/Feature/OrielDeferLoadingTest.php.

function seedDeferLoadingBrowserDemo(): void
{
    $project = Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'active', 'budget' => 120000, 'is_featured' => true]);
    Project::factory()->create(['name' => 'Renderer audit', 'status' => 'planned', 'budget' => 64500, 'is_featured' => false]);
    Project::factory()->create(['name' => 'Docs sweep', 'status' => 'done', 'budget' => 9000, 'is_featured' => false]);

    Task::factory()->count(3)->create(['project_id' => $project->id, 'done' => false]);

    User::factory()->create(['name' => 'Olive Owner', 'email' => 'owner@example.com', 'role' => 'admin']);
}

/**
 * Records every XHR the page sends from BEFORE the page under test is visited:
 * its method, its partial (`X-Inertia-Partial-Data`), its loaded set
 * (`X-Oriel-Loaded`) and whether it is a `router.reload()` (which alone adds
 * `Cache-Control: no-cache`). A cell edit writes through Inertia's own HTTP
 * client, which is an XHR too, so it lands here as a PATCH with no partial.
 *
 * It can also HOLD a deferred node's follow-up in the browser
 * (`window.__dlHold = true`, then `window.__dlRelease()`). This is the second
 * half of the loader-window instrument, and it exists because the first half
 * cannot serve an in-test assertion: Pest's browser server runs inside the
 * test's own process, so SlowSubmits' `usleep` blocks the test code as well,
 * and every assertion made from PHP runs after the delayed response landed.
 * The in-page sampler sees a server-held window; a scan or a click made from
 * PHP needs a browser-held one. A held request that the router cancels is
 * never sent, and its abort is reported to Inertia by hand, because aborting an
 * unsent XHR fires no event and would leave the router's promise hanging.
 *
 * Patched on the prototype so it survives the client-side navigation the tests
 * rely on, and idempotent for the reason recordDeferredPartials() records.
 */
function recordDeferLoadingRequests(): string
{
    return <<<'JS'
        window.__deferLoading = [];
        window.__dlHold = false;
        window.__dlHeld = [];
        if (!window.__deferLoadingProbe) {
            window.__deferLoadingProbe = true;
            const open = XMLHttpRequest.prototype.open;
            const setHeader = XMLHttpRequest.prototype.setRequestHeader;
            const send = XMLHttpRequest.prototype.send;
            const abort = XMLHttpRequest.prototype.abort;
            window.__dlRelease = function () {
                window.__dlHold = false;
                const held = window.__dlHeld;
                window.__dlHeld = [];
                held.forEach(function (entry) {
                    if (!entry.xhr.__dl.aborted) {
                        entry.xhr.__dl.sent = true;
                        send.call(entry.xhr, entry.body);
                    }
                });
            };
            XMLHttpRequest.prototype.abort = function () {
                if (this.__dl && this.__dl.held && !this.__dl.sent) {
                    this.__dl.aborted = true;
                    if (typeof this.onabort === 'function') this.onabort();
                    return;
                }
                if (this.__dl) this.__dl.aborted = true;
                return abort.apply(this, arguments);
            };
            XMLHttpRequest.prototype.open = function (method, url) {
                const entry = { method: String(method).toUpperCase(), url: String(url), only: null, loaded: null, reload: false };
                this.__dl = entry;
                // Done a task after the request ends, past the microtasks that apply its answer.
                this.addEventListener('loadend', () => setTimeout(() => { entry.done = true; }));
                return open.apply(this, arguments);
            };
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                const key = String(name).toLowerCase();
                if (this.__dl) {
                    if (key === 'x-inertia-partial-data') this.__dl.only = value;
                    if (key === 'x-oriel-loaded') this.__dl.loaded = value;
                    if (key === 'cache-control') this.__dl.reload = true;
                }
                return setHeader.call(this, name, value);
            };
            XMLHttpRequest.prototype.send = function (body) {
                if (this.__dl) window.__deferLoading.push(this.__dl);
                if (window.__dlHold && this.__dl && this.__dl.reload && this.__dl.loaded !== null) {
                    this.__dl.held = true;
                    window.__dlHeld.push({ xhr: this, body: body });
                    return;
                }
                if (this.__dl) this.__dl.sent = true;
                return send.call(this, body);
            };
        }
    JS;
}

/** Every request the page sent has ended and its answer has been applied: the list is settled. */
const DEFER_LOADING_SETTLED = 'window.__deferLoading.every((request) => !request.sent || request.done === true)';

/**
 * @return list<array{method: string, url: string, only: ?string, loaded: ?string, reload: bool}>
 */
function deferLoadingRequests(mixed $page): array
{
    return array_map(static fn (mixed $entry): array => (array) $entry, (array) $page->script('window.__deferLoading'));
}

/**
 * @return list<array{method: string, url: string, only: ?string, loaded: ?string, reload: bool}>
 */
function deferLoadingFollowUps(mixed $page, string $only): array
{
    return array_values(array_filter(
        deferLoadingRequests($page),
        static fn (array $request): bool => $request['reload'] && $request['only'] === $only,
    ));
}

/**
 * Samples the projects table every 40ms: whether it is busy, what its loading
 * live region says, how many skeleton and real rows it holds, whether its empty
 * state shows, and where its header row sits.
 */
const DEFER_LOADING_SAMPLE_JS = <<<'JS'
    window.__deferLoadingSamples = [];
    if (window.__deferLoadingTimer) clearInterval(window.__deferLoadingTimer);
    window.__deferLoadingTimer = setInterval(function () {
        const live = document.querySelector('[data-slot="table-loading-live"]');
        const table = live === null ? null : live.parentElement;
        if (table === null) return;
        const body = table.querySelector('[data-slot="table-body"]');
        const head = table.querySelector('[data-slot="table-header"]');
        window.__deferLoadingSamples.push({
            busy: table.getAttribute('aria-busy') === 'true',
            live: live.textContent,
            skeletons: body === null ? 0 : body.querySelectorAll('[data-slot="skeleton"]').length,
            rows: body === null ? 0 : body.querySelectorAll('[data-slot="table-select-row"]').length,
            empty: table.innerText.includes('No records'),
            headTop: head === null ? null : Math.round(head.getBoundingClientRect().top),
            bodyHeight: body === null ? 0 : Math.round(body.getBoundingClientRect().height),
        });
    }, 40);
JS;

const DEFER_LOADING_STOP_JS = <<<'JS'
    clearInterval(window.__deferLoadingTimer);
    window.__deferLoadingTimer = null;
    window.__deferLoadingSamples;
JS;

/**
 * @return list<array{busy: bool, live: string, skeletons: int, rows: int, empty: bool, headTop: ?int, bodyHeight: int}>
 */
function deferLoadingSamples(mixed $page): array
{
    return array_map(static fn (mixed $entry): array => (array) $entry, (array) $page->script(DEFER_LOADING_STOP_JS));
}

/** Opens the demo from the check page, so the probes are in place before its first request. */
function openDeferLoadingDemo(string $query = '', string $mode = 'light'): mixed
{
    $page = visit('/oriel-check'.$query);
    $page = withoutMotion($mode === 'dark' ? $page->inDarkMode() : $page->inLightMode())->assertSee('Oriel link check');

    $page->script(recordDeferLoadingRequests());

    return $page;
}

// ---------------------------------------------------------------------------
// The load trigger: one follow-up per scope, after the paint, naming the set
// ---------------------------------------------------------------------------

it('fetches a deferred table on ONE follow-up per scope after the first paint, naming each key', function () {
    seedDeferLoadingBrowserDemo();

    $page = openDeferLoadingDemo();

    // The positive control is the rest of the test: the same log is full below.
    expect(deferLoadingRequests($page))->toBe([]);

    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertPathIs('/oriel-defer-loading');
    $page->assertSee('Wire protocol v2');

    $envelope = deferLoadingFollowUps($page, 'envelope');
    $feed = deferLoadingFollowUps($page, 'regions.feed');

    expect($envelope)->toHaveCount(1)
        ->and($feed)->toHaveCount(1)
        // Coalesced in one tick: both follow-ups carry both keys.
        ->and(explode(',', (string) $envelope[0]['loaded']))->toEqualCanonicalizing(['projects', 'feed'])
        ->and(explode(',', (string) $feed[0]['loaded']))->toEqualCanonicalizing(['projects', 'feed'])
        // Nothing asked for the section below the fold or the hidden tab.
        ->and((string) $envelope[0]['loaded'])->not->toContain('portfolio-totals')
        ->and((string) $envelope[0]['loaded'])->not->toContain('budget');
});

it('paints the chrome and its own loading body while the records are withheld, then the rows', function () {
    seedDeferLoadingBrowserDemo();

    $page = openDeferLoadingDemo('?slow_load=1500');
    $page->script(DEFER_LOADING_SAMPLE_JS);

    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertSee('Wire protocol v2')
        ->assertScript("window.__deferLoadingSamples.some((sample) => sample.rows > 0 && !sample.busy && sample.live === '')", true);

    $samples = deferLoadingSamples($page);
    $withheld = array_values(array_filter($samples, static fn (array $sample): bool => $sample['live'] === 'Loading...'));
    $arrived = array_values(array_filter($samples, static fn (array $sample): bool => $sample['rows'] > 0));

    // Samples were taken inside the window, or the rest would pass vacuously.
    expect(count($withheld))->toBeGreaterThan(5)
        ->and($arrived)->not->toBeEmpty();

    foreach ($withheld as $sample) {
        expect($sample['busy'])->toBeTrue()
            ->and($sample['skeletons'])->toBeGreaterThan(0)
            ->and($sample['rows'])->toBe(0)
            // The falsehood an ignoring renderer would draw is the property under test, and it
            // never shows.
            ->and($sample['empty'])->toBeFalse();
    }

    $last = $arrived[count($arrived) - 1];

    // The header row is the same row before and after: it does not move.
    expect($last['busy'])->toBeFalse()
        ->and($last['live'])->toBe('')
        ->and($last['headTop'])->toBe($withheld[0]['headTop'])
        // Measured, the skeleton body is five rows under the header: the jump on arrival is
        // recorded, not hidden.
        ->and($withheld[0]['bodyHeight'])->toBeGreaterThan(100);
});

it('passes accessibility on the loader and on arrival, in light mode', function () {
    seedDeferLoadingBrowserDemo();

    // The follow-up is held in the browser, so the loader is a resting state
    // for as long as the scan takes rather than a race against it.
    $page = openDeferLoadingDemo('', 'light');
    $page->script('window.__dlHold = true');
    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertSee('Report scope');

    expect($page->script('document.querySelector(\'[data-slot="table-loading-live"]\').textContent'))->toBe('Loading...');
    $page->assertNoAccessibilityIssues();
    // Still withheld after the scan, so the scan saw the loader.
    expect($page->script('document.querySelector(\'[data-slot="table-loading-live"]\').textContent'))->toBe('Loading...');

    $page->script('window.__dlRelease()');

    $page->assertSee('Wire protocol v2')->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('passes accessibility on the loader and on arrival, in dark mode', function () {
    seedDeferLoadingBrowserDemo();

    // The follow-up is held in the browser, so the loader is a resting state
    // for as long as the scan takes rather than a race against it.
    $page = openDeferLoadingDemo('', 'dark');
    $page->script('window.__dlHold = true');
    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertSee('Report scope');

    expect($page->script('document.querySelector(\'[data-slot="table-loading-live"]\').textContent'))->toBe('Loading...');
    $page->assertNoAccessibilityIssues();
    // Still withheld after the scan, so the scan saw the loader.
    expect($page->script('document.querySelector(\'[data-slot="table-loading-live"]\').textContent'))->toBe('Loading...');

    $page->script('window.__dlRelease()');

    $page->assertSee('Wire protocol v2')->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

// ---------------------------------------------------------------------------
// The viewport trigger: a section and a tab
// ---------------------------------------------------------------------------

it('fetches a deferred section only once it scrolls into view', function () {
    seedDeferLoadingBrowserDemo();

    $page = openDeferLoadingDemo();
    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertSee('Wire protocol v2');

    // Below the fold: asked for by nothing yet, and drawing its placeholder.
    expect(implode(',', array_column(deferLoadingRequests($page), 'loaded')))->not->toContain('portfolio-totals')
        ->and($page->script('document.querySelectorAll(\'[data-oriel-withheld][role="status"][aria-busy="true"]\').length'))->toBe(2);

    $page->script('document.querySelector(\'[data-oriel-withheld]\').scrollIntoView({ block: "center" })');
    $page->assertSee('Open tasks');

    $asked = array_values(array_filter(
        deferLoadingFollowUps($page, 'envelope'),
        static fn (array $request): bool => str_contains((string) $request['loaded'], 'portfolio-totals'),
    ));

    expect($asked)->toHaveCount(1);
});

it('fetches a deferred tab when it is chosen', function () {
    seedDeferLoadingBrowserDemo();

    $page = openDeferLoadingDemo();
    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertSee('Wire protocol v2');

    // Nothing has named the tab yet: the positive control for the ask below.
    expect(implode(',', array_column(deferLoadingRequests($page), 'loaded')))->not->toContain('budget');

    // The withheld read below is an absence, so it waits for the settled list first (rule 13): the
    // viewport-deferred section beside the tab sends its own follow-ups around the click, and one
    // sent before the click does not name the tab.
    $page->click('[data-oriel-tab-trigger="budget"]')
        ->assertSee('Largest budget')
        ->assertScript(DEFER_LOADING_SETTLED, true);

    // At least one: once the key is in the loaded set every later follow-up
    // names it too, which is the memory working rather than a second ask.
    $asked = array_values(array_filter(
        deferLoadingFollowUps($page, 'envelope'),
        static fn (array $request): bool => str_contains((string) $request['loaded'], 'budget'),
    ));

    expect(count($asked))->toBeGreaterThanOrEqual(1)
        ->and($page->script('document.querySelector(\'[data-oriel-tab-panel="budget"] [data-oriel-withheld]\')'))->toBeNull();
});

// ---------------------------------------------------------------------------
// The interplay cells
// ---------------------------------------------------------------------------

it('lets a sort pressed before the records arrive fill the table, and the stale follow-up never reverts it', function () {
    seedDeferLoadingBrowserDemo();

    $page = openDeferLoadingDemo();
    $page->script('window.__dlHold = true');
    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertSee('Report scope');

    // Still withheld, with its follow-up held: this is the loader window.
    expect($page->script('document.querySelector(\'[data-slot="table-loading-live"]\').textContent'))->toBe('Loading...');

    $page->click('th button:has-text("Budget")')->assertQueryStringHas('sort', 'budget');
    $page->assertSee('Docs sweep');

    // Release whatever is still held. The table's own follow-up was superseded
    // by the sort, so it is never sent; without that, its older response would
    // land now and put the unsorted rows back (the mutation seam for supersede).
    $page->script('window.__dlRelease()');
    $page->assertScript(DEFER_LOADING_SETTLED, true);

    $stale = array_values(array_filter(
        deferLoadingFollowUps($page, 'envelope'),
        static fn (array $request): bool => ($request['held'] ?? false) === true,
    ));

    expect($stale)->toHaveCount(1)
        ->and($stale[0]['aborted'] ?? false)->toBeTrue();

    $sort = array_values(array_filter(
        deferLoadingRequests($page),
        static fn (array $request): bool => ! $request['reload'] && $request['only'] === 'envelope',
    ));

    // The sort named the table, which is what filled it.
    expect($sort)->toHaveCount(1)
        ->and((string) $sort[0]['loaded'])->toContain('projects');

    // Well past the stale follow-up's own delay, the sort still holds.
    $first = $page->script('document.querySelector(\'[data-slot="table-body"] tr td:nth-child(2)\').innerText');

    expect($first)->toBe('Docs sweep')
        ->and($page->script('location.search'))->toContain('sort=budget');
});

it('fetches again after a bulk action, a full visit that withholds the table again without remounting it', function () {
    seedDeferLoadingBrowserDemo();

    $page = openDeferLoadingDemo();
    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertSee('Wire protocol v2');

    expect(deferLoadingFollowUps($page, 'envelope'))->toHaveCount(1);

    $page->click('[data-slot="table-body"] tr:first-child [data-slot="table-select-row"]')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Mark reviewed')
        ->assertSee('Marked reviewed')
        ->assertSee('Wire protocol v2');

    $posts = array_values(array_filter(deferLoadingRequests($page), static fn (array $request): bool => $request['method'] === 'POST'));

    // The positive control that the bulk action really fired, and then the
    // second follow-up its withheld response asked for.
    expect($posts)->toHaveCount(1)
        ->and(deferLoadingFollowUps($page, 'envelope'))->toHaveCount(2);
});

it('applies a saved view through a state visit that fills, where saving one re-keys the page and fetches again', function () {
    seedDeferLoadingBrowserDemo();

    $page = visit('/oriel-check?as=owner@example.com');
    $page = withoutMotion($page->inLightMode())->assertSee('Oriel link check');
    $page->script(recordDeferLoadingRequests());
    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertSee('Wire protocol v2');

    // APPLY: a partial that carries the loaded set, so it fills, and no second
    // follow-up is needed.
    $page->click('[data-slot="table-saved-views-trigger"]')
        ->click('[data-slot="table-saved-view"][data-view-key="richest"]')
        ->assertQueryStringHas('view', 'richest');

    $apply = array_values(array_filter(
        deferLoadingRequests($page),
        static fn (array $request): bool => ! $request['reload'] && $request['only'] === 'envelope',
    ));

    expect($apply)->toHaveCount(1)
        ->and((string) $apply[0]['loaded'])->toContain('projects')
        ->and(deferLoadingFollowUps($page, 'envelope'))->toHaveCount(1);

    // SAVE: a full visit with no preserveState, so the page re-keys, the table
    // mounts withheld, and asks again. A state that IS a view offers no save,
    // so the reader sorts first (a state visit that fills, not a follow-up).
    $page->click('th button:has-text("Project")')->assertQueryStringHas('sort', 'name');
    $page->click('[data-slot="table-saved-views-trigger"]')
        ->click('[data-slot="table-saved-views-save"]')
        ->type('[data-slot="table-saved-view-label"]', 'Rich projects')
        ->click('[data-slot="table-saved-view-confirm"]')
        ->assertSee('View saved')
        ->assertSee('Wire protocol v2');

    expect(deferLoadingFollowUps($page, 'envelope'))->toHaveCount(2);
});

it('re-evaluates a reactive form without ever returning the loaded table to its loader', function () {
    seedDeferLoadingBrowserDemo();

    $page = openDeferLoadingDemo();
    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertSee('Wire protocol v2');

    $page->script(DEFER_LOADING_SAMPLE_JS);

    $page->click('[data-oriel-select="scope"]')
        ->click('[role="option"] >> text="Featured only"')
        ->assertSee('Why featured only?');

    $samples = deferLoadingSamples($page);
    $reactive = array_values(array_filter(
        deferLoadingRequests($page),
        static fn (array $request): bool => $request['method'] === 'POST' && str_contains($request['url'], '_oriel/reactive'),
    ));

    // The form asks for itself alone, so the table is not rebuilt by it at all.
    expect($reactive)->toHaveCount(1)
        ->and($reactive[0]['only'])->toBe('formScope')
        ->and((string) $reactive[0]['loaded'])->toContain('projects')
        ->and($samples)->not->toBeEmpty()
        ->and(array_filter($samples, static fn (array $sample): bool => $sample['busy'] || $sample['rows'] === 0))->toBe([])
        ->and(deferLoadingFollowUps($page, 'envelope'))->toHaveCount(1);
});

it('keeps a sorted table sorted through a reactive re-evaluation (ADR-0099 review, finding 6)', function () {
    seedDeferLoadingBrowserDemo();

    $page = openDeferLoadingDemo();
    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertSee('Wire protocol v2');

    $page->click('th button:has-text("Budget")')->assertQueryStringHas('sort', 'budget')->assertSee('Docs sweep');

    $first = 'document.querySelector(\'[data-slot="table-body"] tr td:nth-child(2)\').innerText';

    expect($page->script($first))->toBe('Docs sweep');

    $page->click('[data-oriel-select="scope"]')
        ->click('[role="option"] >> text="Featured only"')
        ->assertSee('Why featured only?');

    $reactive = array_values(array_filter(
        deferLoadingRequests($page),
        static fn (array $request): bool => $request['method'] === 'POST' && str_contains($request['url'], '_oriel/reactive'),
    ));

    // The request carried the page's state, and the order the reader sees held.
    expect($reactive)->toHaveCount(1)
        ->and($reactive[0]['url'])->toContain('sort=budget')
        ->and($page->script($first))->toBe('Docs sweep');
});

it('asks again for a follow-up that a reactive post cancelled (ADR-0099 review, finding 1)', function () {
    seedDeferLoadingBrowserDemo();

    $page = openDeferLoadingDemo();
    $page->script('window.__dlHold = true');
    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertSee('Report scope');

    // Both follow-ups are held. The reactive post goes to another path, so Inertia cancels the
    // async requests aimed at the page it leaves, and both follow-ups are owed. The post asks for the form alone, so the form's
    // answer lands while the tables are still waiting: filling them is the re-asked follow-ups'
    // job, not the form's.
    $page->click('[data-oriel-select="scope"]')
        ->click('[role="option"] >> text="Featured only"')
        ->assertSee('Why featured only?')
        ->assertDontSee('Wire protocol v2');

    $page->script('window.__dlRelease()');
    $page->assertSee('Wire protocol v2');
    $page->assertScript(DEFER_LOADING_SETTLED, true);

    $feed = deferLoadingFollowUps($page, 'regions.feed');

    expect($feed[0]['aborted'] ?? false)->toBeTrue()
        ->and(count($feed))->toBeGreaterThanOrEqual(2)
        ->and($page->script('document.querySelectorAll(\'[data-slot="table-loading-live"]\')[1].textContent'))->toBe('')
        ->and((int) $page->script('document.querySelectorAll(\'[data-slot="table-body"]\')[1].querySelectorAll("tr").length'))->toBe(3);
});

it('saves a cell edit without any page request, so the loaded table stays loaded', function () {
    seedDeferLoadingBrowserDemo();

    $page = openDeferLoadingDemo();
    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertSee('Wire protocol v2');

    $partials = static fn (): int => count(array_filter(deferLoadingRequests($page), static fn (array $request): bool => $request['only'] !== null));
    $before = $partials();

    // Settled once the PATCH has been answered: a page request its answer set off is sent by then.
    $page->click('[data-slot="table-body"] tr:nth-child(2) [data-slot="table-edit-toggle"]')
        ->assertScript("window.__deferLoading.some((request) => request.method === 'PATCH' && request.done === true)", true)
        ->assertScript(DEFER_LOADING_SETTLED, true);

    $patches = array_values(array_filter(
        deferLoadingRequests($page),
        static fn (array $request): bool => $request['method'] === 'PATCH' && str_contains($request['url'], '/cell'),
    ));

    // The positive control: the edit really went out, through the non-visit seam.
    expect($patches)->toHaveCount(1)
        ->and($partials())->toBe($before)
        ->and($page->script('document.querySelector(\'[data-slot="table-loading-live"]\').textContent'))->toBe('');
});

it('starts the region table\'s poll after its records arrive, naming the loaded set on every tick', function () {
    seedDeferLoadingBrowserDemo();

    $page = openDeferLoadingDemo();
    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertSee('Wire protocol v2');

    // The 5s poll is the input, so the wait reaches past it, and it ends on the tick's request.
    eventually(fn () => expect(count(deferLoadingFollowUps($page, 'regions.feed')))->toBeGreaterThanOrEqual(2), 10_000);
    $page->assertScript(DEFER_LOADING_SETTLED, true);

    $feed = deferLoadingFollowUps($page, 'regions.feed');

    // The first is the table's own follow-up; every later one is a poll tick.
    expect(count($feed))->toBeGreaterThanOrEqual(2);

    foreach ($feed as $request) {
        expect(explode(',', (string) $request['loaded']))->toContain('feed');
    }

    expect($page->script('document.querySelectorAll(\'[data-slot="table-loading-live"]\')[1].textContent'))->toBe('');
});

it('keeps a sort on the address bar when a region poll sent before it lands after it (ADR-0099 filing 2)', function () {
    seedDeferLoadingBrowserDemo();

    $page = openDeferLoadingDemo();
    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertSee('Wire protocol v2')->assertSee('Docs sweep');

    // Hold the next poll tick in the browser, so it is in flight across the sort.
    $page->script('window.__dlHold = true');

    $held = static fn (): array => array_values(array_filter(
        deferLoadingFollowUps($page, 'regions.feed'),
        static fn (array $request): bool => ($request['held'] ?? false) === true,
    ));

    eventually(fn () => expect($held())->toHaveCount(1), 10_000);

    $page->click('th button:has-text("Budget")')->assertQueryStringHas('sort', 'budget');

    $page->script('window.__dlRelease()');
    $page->assertScript(DEFER_LOADING_SETTLED, true);

    // The held tick was sent, not cancelled, so its response is what landed.
    expect($held()[0]['sent'] ?? false)->toBeTrue()
        ->and($held()[0]['aborted'] ?? false)->toBeFalse()
        ->and($page->script('location.search'))->toContain('sort=budget');
});

// A tick sent before a state visit in its own region. preserveUrl keeps the address bar, but the
// tick's response is still the older page, and nothing supersedes a poll, so it would land after
// the newer visit and put the older rows back. The state visit here is a page change, the feed
// table's one state control; a sort goes through the same navigate() and the same `only`.
it('keeps the newer page\'s rows when a region poll sent before a page change in that region lands after it', function () {
    seedDeferLoadingBrowserDemo();

    $project = Project::query()->firstOrFail();

    foreach (range(1, 8) as $n) {
        Task::factory()->create(['project_id' => $project->id, 'title' => "Feed task {$n}", 'done' => false]);
    }

    $page = openDeferLoadingDemo();
    $page->click('[aria-label="Demo pages"] >> text=Defer loading')->assertSee('Feed task 8');

    // Hold the next poll tick in the browser, so it is in flight across the page change.
    $page->script('window.__dlHold = true');

    $held = static fn (): array => array_values(array_filter(
        deferLoadingFollowUps($page, 'regions.feed'),
        static fn (array $request): bool => ($request['held'] ?? false) === true,
    ));

    eventually(fn () => expect($held())->toHaveCount(1), 10_000);

    $page->click('[data-slot="card"]:has-text("Recent tasks") [aria-label="Next page"]')->assertSee('Feed task 3');

    expect($page->script('location.search'))->toContain('feed%5Bpage%5D=2');

    $page->script('window.__dlRelease()');
    $page->assertScript(DEFER_LOADING_SETTLED, true);

    // The reader's page is what stays on screen, and the address bar agrees.
    expect($page->script('[...document.querySelectorAll(\'[data-slot="table-body"]\')].map((b) => b.textContent).join(" ")'))
        ->toContain('Feed task 3')
        ->not->toContain('Feed task 8')
        ->and($page->script('location.search'))->toContain('feed%5Bpage%5D=2');

    // The request: the page change cancelled the held tick, so it was never sent, where the
    // address-bar test above sends its tick on purpose.
    expect($held()[0]['aborted'] ?? false)->toBeTrue()
        ->and($held()[0]['sent'] ?? false)->toBeFalse();

    // The poll resumes once the page change has landed, on the newer URL: a tick after the held one.
    $ticks = count(deferLoadingFollowUps($page, 'regions.feed'));

    eventually(function () use ($page, $ticks): void {
        $feed = deferLoadingFollowUps($page, 'regions.feed');

        expect(count($feed))->toBeGreaterThan($ticks)
            ->and($feed[count($feed) - 1]['url'])->toContain('feed%5Bpage%5D=2');
    }, 10_000);
});
