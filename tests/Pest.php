<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\AxeGateRecorder;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;
use Pest\Browser\Api\PendingAwaitablePage;
use Pest\Browser\Cleanables\Inertia;
use Pest\Browser\Enums\ColorScheme;
use Pest\Browser\Execution;
use Pest\Browser\GlobalState;
use Pest\Browser\Playwright\Client;
use Pest\Browser\Playwright\Context;
use Pest\Browser\Playwright\Page;
use Pest\Browser\Playwright\Playwright;
use Pest\Plugins\Parallel;
use Tests\Support\AxeIncompleteGate;
use Tests\TestCase;

// The browser suite's second mode. A page-level `->inDarkMode()` sets a per-page
// `colorScheme` option that overrides this default, so tests that already choose
// a theme keep it and every other test flips. That makes `ORIEL_AXE_MODE=dark`
// a whole-suite dark pass rather than a partial one, which is what the axe gate
// needs: a needs-review contrast finding exists in one theme and not the other.
if (env('ORIEL_AXE_MODE') === 'dark') {
    Playwright::setColorScheme(ColorScheme::DARK);
}

// Read by every --parallel worker, where `--trace` never arrives. Recording starts before each test,
// so this records every test and keeps the traces of the failures.
if (env('ORIEL_BROWSER_TRACE')) {
    Playwright::setShouldTrace(open: false);
}

// Every process (each --parallel worker included) gets its own storage directory, removed when it
// exits, so no upload, export, seeded image, fake disk, session or log lands in the working tree.
// The app reads it before it loads its configuration; the axe ledger keeps its own fixed directory.
// A --parallel worker the runner stops with a signal skips its shutdown function, so each process
// first removes the directories of processes that are gone.
foreach (glob(sys_get_temp_dir().'/oriel-test-storage-*-*') ?: [] as $stale) {
    if (! posix_kill((int) explode('-', basename($stale))[3], 0)) {
        (new Filesystem)->deleteDirectory($stale);
    }
}
$storage = sys_get_temp_dir().'/oriel-test-storage-'.getmypid().'-'.bin2hex(random_bytes(4));
foreach (['app/public', 'app/private', 'framework/cache/data', 'framework/sessions', 'framework/testing', 'framework/views', 'logs'] as $directory) {
    mkdir("{$storage}/{$directory}", 0777, true);
}
// The browser server serves public_path('storage'), so this process gets its own public folder whose
// storage link reaches its own public disk, and the faked public disk shares that root (under
// --parallel, Storage::fake() roots it at public_test_{token}).
mkdir("{$storage}/public");
foreach (array_diff(scandir(dirname(__DIR__).'/public') ?: [], ['.', '..', 'storage']) as $entry) {
    symlink(dirname(__DIR__)."/public/{$entry}", "{$storage}/public/{$entry}");
}
symlink("{$storage}/app/public", "{$storage}/public/storage");
mkdir("{$storage}/framework/testing/disks");
symlink("{$storage}/app/public", "{$storage}/framework/testing/disks/public".(isset($_SERVER['TEST_TOKEN']) ? "_test_{$_SERVER['TEST_TOKEN']}" : ''));
$_ENV['LARAVEL_STORAGE_PATH'] = $_SERVER['LARAVEL_STORAGE_PATH'] = $storage;
register_shutdown_function(static fn () => (new Filesystem)->deleteDirectory($storage));

// Names a --parallel run for the axe ledger. This is the parent process, which boots this file
// before it starts the workers, and every worker inherits the name: a worker's first browser test
// clears every other run's ledgers by it, and never its own run's (`AxeGateRecorder::startRun()`).
// Only the name is set here, nothing is deleted, so a parallel run without a browser test is
// harmless to a browser run beside it.
if (Parallel::isEnabled() && ! Parallel::isWorker()) {
    $_ENV['ORIEL_AXE_RUN'] = $_SERVER['ORIEL_AXE_RUN'] = bin2hex(random_bytes(4));
}

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Browser tests run under RefreshDatabase: the app shares its own unread-notifications count on
// every response, so every page reads a table through the shared prop. Swallowing a QueryException
// in the share and reporting zero would hide a real outage behind a silent badge; every real
// deployment has the tables.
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
//      boot (zero host wiring), so the flush wipes it and it is never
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
        // One ledger per run: the collector appends, so without this a run would read the last
        // one's findings too.
        AxeGateRecorder::startRun();

        config([
            'session.driver' => 'file',
            'session.files' => temporarySessionDirectory(),
            'session.secure' => false,
        ]);

        $this->app->instance(
            ExceptionHandler::class,
            $this->app->make(Handler::class),
        );
        $dropInertiaCleaner();
    })
    ->use(RefreshDatabase::class)
    // The needs-review gate. The page-side recorder in `app.blade.php` posts every axe run to the
    // collector; this is where the suite reads it back and decides. Keeping the verdict here
    // rather than in the page is the point: the page reports, the suite judges. It also means no
    // call site changes: every `assertNoAccessibilityIssues()` call and the hand-rolled scan
    // inside `assertOpenOverlayAccessible()` are gated by this without being edited.
    //
    // Findings are attributed to the test that reached the state, because a needs-review finding
    // on an open modal is only reproducible by whatever opened it. The marker closes each test's
    // window.
    ->afterEach(function (): void {
        deleteTemporarySessionDirectory();

        $path = AxeGateRecorder::path();

        if (! is_file($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $unexcused = AxeIncompleteGate::unexcused(
            AxeIncompleteGate::read($path, AxeGateRecorder::cursor()),
        );

        AxeGateRecorder::marker($this->name(), class_basename($this));

        AxeGateRecorder::advance(count($lines) + 1);

        expect($unexcused)->toBeEmpty(
            "axe raised needs-review findings no documented exception covers.\n\n"
            .implode("\n\n", $unexcused)
            ."\n\nEither this is a real defect, or it needs an entry in "
            .'Tests\\Support\\AxeIncompleteGate::exceptions() naming the mechanism and a falsifier.',
        );
    })
    ->in('Browser');

/**
 * A fresh directory for the file session store, outside storage/: the store's garbage collector
 * would otherwise sweep the developer's own sessions and every run would leave its own behind.
 * The caller deletes it after the test.
 */
function temporarySessionDirectory(): string
{
    $directory = sys_get_temp_dir().'/oriel-sessions-'.bin2hex(random_bytes(8));
    File::ensureDirectoryExists($directory);

    return $directory;
}

function deleteTemporarySessionDirectory(): void
{
    $directory = (string) config('session.files');

    // A hook that failed before pointing the store at its own directory leaves storage's in config.
    if (str_starts_with($directory, sys_get_temp_dir().'/oriel-sessions-')) {
        File::deleteDirectory($directory);
    }
}

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/**
 * Waits until the Inertia app has drawn its first tree into `#app`. visit() returns on `load`,
 * and the app mounts 10 to 40ms after it (the page component resolves asynchronously), so a
 * script() read straight after a visit races the mount; one lost it on the two vCPU runner
 * under --parallel. The assertions retry and wait by themselves; script() reads once.
 *
 * The shell is a persistent layout, so `#app > *` is there before the page: since ADR-0175 the page
 * holds its first draw until the table or form chunk its tree needs has landed. It therefore also
 * waits for the page's own content (the shell's content area, or the simple page's card) to hold an
 * element, so a read straight after it finds the fields and the table.
 *
 * @template T
 *
 * @param  T  $page
 * @return T
 */
function awaitMounted($page)
{
    $page->assertPresent('#app > *');

    eventually(fn () => expect($page->script(<<<'JS'
        (() => {
            const content = document.querySelector('[data-slot="shell-content-limit"], [data-slot="simple-main"]');

            return content === null || content.childElementCount > 0;
        })()
        JS))->toBeTrue());

    return $page;
}

/**
 * Zeroes CSS animation and transition durations on a browser page, so an axe
 * pass on a freshly-opened overlay measures the settled colours rather than a
 * mid-animation frame. A reka dropdown or dialog fades in over ~100ms, and axe
 * honours the transient ancestor opacity, reading correct dark tokens as a
 * washed-out low-contrast colour if it samples that frame. Injecting this before
 * the overlay opens keeps the accessibility check on the real resting state.
 * It waits for the drawn app first, since the page it hands back is read at once.
 *
 * @template T
 *
 * @param  T  $page
 * @return T
 */
function withoutMotion($page)
{
    awaitMounted($page);

    $page->script(
        "(() => { const s = document.createElement('style');"
        ." s.textContent = '*,*::before,*::after{animation-duration:0s !important;animation-delay:0s !important;transition-duration:0s !important;transition-delay:0s !important}';"
        .' document.head.appendChild(s); })()'
    );

    return $page;
}

/**
 * Scrolls each lazy relation manager on the page into view, as a reader does, until none is
 * withheld any more, then back to the top. A manager's table asks for its rows when it enters the
 * viewport, so one below the fold stays on its loading body until then. One in a closed tab panel
 * is not drawn, so it is left to the tab.
 *
 * @template T
 *
 * @param  T  $page
 * @return T
 */
function showManagers($page)
{
    awaitMounted($page);

    eventually(fn () => expect($page->script(<<<'JS'
        (() => {
            // A withheld table says "Loading" in its live region until its rows arrive.
            const waiting = [...document.querySelectorAll('[data-slot="table-loading-live"]')]
                .filter((live) => live.textContent.trim() !== '')
                .map((live) => live.parentElement)
                .filter((table) => table.offsetParent !== null);
            waiting[0]?.scrollIntoView({ block: 'center' });
            return waiting.length;
        })()
        JS))->toBe(0));

    $page->script('window.scrollTo(0, 0)');

    return $page;
}

/**
 * Retries an expectation over the page until it holds, through the plugin's own assertion retry,
 * so a read of the page waits on the property it asserts rather than on a sleep before it.
 * `$timeout` stretches past the plugin's 5s default only where the property is a timer's.
 */
function eventually(callable $expectation, int $timeout = 5_000): mixed
{
    $previous = Playwright::timeout();
    Playwright::setTimeout($timeout);

    try {
        return Execution::instance()->waitForExpectation($expectation);
    } finally {
        Playwright::setTimeout($previous);
    }
}

/**
 * Runs asynchronous work in the page once and waits for what it settles to outside the page. Since
 * Playwright 1.62 the plugin's one second attempt timeout applies to evaluate, so an awaited
 * `script()` that outlasts a second is run again (an upload picked twice, axe started while it
 * still runs). `$promise` is an expression that evaluates to a promise or a value; it is started
 * by a script that returns at once, and `eventually()` reads its settled value. A rejection fails.
 * `$timeout` bounds the work itself, so a slow scan or upload is given its own bound.
 */
function settledScript($page, string $promise, int $timeout = 5_000): mixed
{
    $id = json_encode(uniqid('settled', true));
    $page->script('(() => { window.__settled ??= {}; Promise.resolve().then(() => '.$promise.').then('
        .'(value) => { window.__settled['.$id.'] = { value: value === undefined ? null : value }; },'
        .' (error) => { window.__settled['.$id.'] = { error: String(error && error.stack || error) }; }); return true; })()');

    return eventually(function () use ($page, $id): mixed {
        $settled = $page->script('window.__settled['.$id.'] ?? null');

        expect($settled)->not->toBeNull()
            ->and($settled['error'] ?? null)->toBeNull();

        return $settled['value'];
    }, $timeout);
}

/**
 * Resizes the viewport and waits for the width to reach the page. A media query's change is
 * reported, and a ResizeObserver's notification delivered, inside the rendering step, so once two
 * frames have run at the new width every matchMedia listener and observer has fired and the
 * re-render it scheduled has flushed. The frame is the signal, not a stand-in for a duration.
 *
 * @template T
 *
 * @param  T  $page
 * @return T
 */
function resizeAndSettle($page, int $width, int $height = 900)
{
    $page->resize($width, $height);

    return $page->assertScript(
        'new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(() => resolve(window.innerWidth))))',
        $width,
    );
}

/**
 * Holds every background read in the browser (a GET carrying `X-Oriel-Background: 1` or an Inertia
 * partial, which is how a lazy manager, a lazy widget and a deferred region ask) until a write
 * whose URL matches `$releaseOn` (a regular expression) has been sent, then sends them right
 * behind it, as a read the network delayed. It orders what the browser sends, not what the server
 * handles: Pest's browser server reads a request's body through a buffer that can suspend, so a
 * read without a body sent a millisecond after a write can be handled first. A test whose outcome
 * needs the server to handle the write before the read belongs at the feature layer
 * (tests/Feature/Blog/BlogSaveRaceTest.php). Every request is recorded in `window.__bg` with its send
 * order (`sentAt`). A held read the router aborts (a page visit cancels the follow-ups in flight)
 * has its abort reported to Inertia by hand, since aborting an unsent XHR fires no event, and still
 * reaches the server at release as a copy Inertia never sees, as an aborted request already on the
 * wire does. Patched on the prototype so it survives client side navigation, and idempotent.
 * `window.__bgRelease()` sends the held reads at once, for a write in another tab to call.
 */
function holdBackgroundReads(string $releaseOn): string
{
    return 'window.__bgReleaseOn = new RegExp('.json_encode($releaseOn).');'.<<<'JS'
        window.__bg = [];
        window.__bgSeq = 0;
        window.__bgHeld = [];
        if (!window.__bgProbe) {
            window.__bgProbe = true;
            const open = XMLHttpRequest.prototype.open;
            const setHeader = XMLHttpRequest.prototype.setRequestHeader;
            const send = XMLHttpRequest.prototype.send;
            const abort = XMLHttpRequest.prototype.abort;
            XMLHttpRequest.prototype.open = function (method, url) {
                const entry = { method: String(method).toUpperCase(), url: String(url), headers: [], background: false, partial: null, held: false, sentAt: null, done: false, aborted: false, status: null };
                this.__bg = entry;
                this.addEventListener('loadend', () => { entry.done = true; entry.status = this.status; });
                return open.apply(this, arguments);
            };
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                const lower = String(name).toLowerCase();
                if (this.__bg && lower === 'x-oriel-background') this.__bg.background = String(value) === '1';
                if (this.__bg && lower === 'x-inertia-partial-data') this.__bg.partial = String(value);
                if (this.__bg) this.__bg.headers.push([name, value]);
                return setHeader.call(this, name, value);
            };
            XMLHttpRequest.prototype.abort = function () {
                if (this.__bg && this.__bg.held && this.__bg.sentAt === null) {
                    this.__bg.aborted = true;
                    this.__bg.done = true;
                    if (typeof this.onabort === 'function') this.onabort();
                    return;
                }
                return abort.apply(this, arguments);
            };
            XMLHttpRequest.prototype.send = function (body) {
                const entry = this.__bg;
                if (!entry) return send.call(this, body);
                window.__bg.push(entry);
                if (window.__bgReleaseOn !== null && entry.method === 'GET' && (entry.background || entry.partial !== null)) {
                    entry.held = true;
                    window.__bgHeld.push({ xhr: this, body: body });
                    return;
                }
                entry.sentAt = ++window.__bgSeq;
                const result = send.call(this, body);
                if (window.__bgReleaseOn !== null && entry.method !== 'GET' && window.__bgReleaseOn.test(entry.url)) {
                    window.__bgRelease();
                }
                return result;
            };
            window.__bgRelease = function () {
                window.__bgReleaseOn = null;
                window.__bgHeld.splice(0).forEach(function (held) {
                    const late = held.xhr.__bg;
                    late.sentAt = ++window.__bgSeq;
                    if (!late.aborted) return send.call(held.xhr, held.body);
                    const copy = new XMLHttpRequest();
                    open.call(copy, late.method, late.url);
                    late.headers.forEach(function (header) { setHeader.call(copy, header[0], header[1]); });
                    copy.addEventListener('loadend', function () { late.status = copy.status; });
                    send.call(copy, held.body);
                });
            };
        }
        // Not a function: Playwright calls an evaluated function, which would invoke the patched send.
        true;
    JS;
}

/**
 * The requests holdBackgroundReads() recorded.
 *
 * @return list<array{method: string, url: string, headers: list<array{string, string}>, background: bool, partial: ?string, held: bool, sentAt: ?int, done: bool, aborted: bool, status: ?int}>
 */
function backgroundReadRequests($page): array
{
    return array_map(static fn (mixed $entry): array => (array) $entry, (array) $page->script('window.__bg'));
}

/**
 * Holds the real write to `$urlPattern` (a regular expression over the request URL) inside the
 * browser until `window.__releaseWrites()` is called, so a state that exists only while a request is
 * in flight can be read at leisure (rule 12). A Precognition validate-only request is not a write
 * and passes. Every write it saw is in `window.__writes`, in send order, `held` while it waits.
 */
function holdWrites(string $urlPattern): string
{
    return 'window.__holdWritesPattern = new RegExp('.json_encode($urlPattern).');'.<<<'JS'
        window.__writes = [];
        window.__heldWrites = [];
        if (!window.__holdWritesProbe) {
            window.__holdWritesProbe = true;
            const open = XMLHttpRequest.prototype.open;
            const setHeader = XMLHttpRequest.prototype.setRequestHeader;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) {
                this.__write = { method: String(method).toUpperCase(), url: String(url), precognitive: false, held: false };
                return open.apply(this, arguments);
            };
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                if (this.__write && String(name).toLowerCase() === 'precognition') this.__write.precognitive = true;
                return setHeader.call(this, name, value);
            };
            XMLHttpRequest.prototype.send = function (body) {
                const entry = this.__write;
                if (!entry || entry.method === 'GET' || entry.precognitive || !window.__holdWritesPattern.test(entry.url)) return send.call(this, body);
                window.__writes.push(entry);
                entry.held = true;
                window.__heldWrites.push(() => { entry.held = false; send.call(this, body); });
            };
            window.__releaseWrites = () => window.__heldWrites.splice(0).forEach((release) => release());
        }
        // Not a function: Playwright calls an evaluated function, which would invoke the patched send.
        true;
    JS;
}

/**
 * How a list sits in the window: whether the page itself scrolls sideways, whether the table's own box
 * does, the drawn column headings, and whether the first row's last cell (the row actions) lies inside
 * the box once the box is scrolled to its end. The demo lets a wide table scroll inside its box.
 *
 * @return array{pageOverflow: int, boxOverflows: bool, actionsReachable: bool, headers: list<string>}
 */
function listReach($page): array
{
    return $page->script(<<<'JS'
        (() => {
            const table = document.querySelector('[data-slot="table-body"]').closest('table');
            const box = table.parentElement;
            const page = document.scrollingElement;
            const boxOverflows = box.scrollWidth > box.clientWidth && ['auto', 'scroll'].includes(getComputedStyle(box).overflowX);
            box.scrollLeft = box.scrollWidth;
            const cell = [...table.querySelector('[data-slot="table-body"] tr').querySelectorAll('td')].at(-1).getBoundingClientRect();
            const edge = box.getBoundingClientRect();
            const reach = { pageOverflow: page.scrollWidth - page.clientWidth, boxOverflows, actionsReachable: cell.left >= edge.left && cell.right <= edge.right + 0.5, headers: [...table.querySelectorAll('thead th')].filter((th) => th.offsetWidth > 0).map((th) => th.textContent.trim()).filter(Boolean) };
            box.scrollLeft = 0;
            return reach;
        })()
    JS);
}

/**
 * Loads axe-core into the page for a test that calls axe itself. The browser plugin loads it only
 * inside its own accessibility assertion (5.2.0), so this loads the same build, once per page.
 *
 * @template T
 *
 * @param  T  $page
 * @return T
 */
function withAxe($page)
{
    if ($page->script('typeof window.axe === "undefined"') === true) {
        $page->script((string) file_get_contents(base_path('vendor/pestphp/pest-plugin-browser/resources/js/axe.min.js')));
    }

    return $page;
}

/**
 * Waits until a dialog is open and reka has hidden the chrome behind it, the settled state an
 * open-modal scan describes. The predicate is the axe recorder's own (`app.blade.php`).
 *
 * @template T
 *
 * @param  T  $page
 * @return T
 */
function awaitDialogOpen($page)
{
    return $page->assertScript('window.__orielScanState().modalOpen && window.__orielScanState().chromeHidden', true);
}

/**
 * Waits until no dialog is in the DOM and the chrome is no longer hidden. A closing reka dialog
 * stays mounted until its exit animation ends, so whatever its submit painted (a toast) can be
 * seen first, and a scan started then sees the dialog leave halfway through.
 *
 * @template T
 *
 * @param  T  $page
 * @return T
 */
function awaitDialogClosed($page)
{
    return $page->assertScript('!window.__orielScanState().modalOpen && !window.__orielScanState().chromeHidden', true);
}

/**
 * Axe over a page whose open overlay has suppressed the rest of the document, which
 * `assertNoAccessibilityIssues()` cannot scan.
 *
 * THE MECHANISM. `SelectContentImpl` calls the shared `useHideOthers(content)`, which delegates
 * to the `aria-hidden` package's `hideOthers()`, the variant that writes `aria-hidden="true"`
 * and nothing else, where its sibling `suppressOthers()` would prefer `inert`. So every element
 * outside the open listbox is hidden from assistive tech while staying in the tab order, and
 * axe's `aria-hidden-focus` (serious) fails on whatever focusable chrome sits underneath: on
 * `/oriel-form` that is 17 nodes, the host nav anchors, the global-search input, the appearance
 * toggle and `<main>`. The failing check is `focusable-not-tabbable`, and it fails rather than
 * passing because axe's `isModalOpen()` heuristic looks for `dialog, [role=dialog],
 * [aria-modal=true]` and a listbox is none of them.
 *
 * WHY EXCLUDING IT IS HONEST RATHER THAN A CONCESSION. The finding is a false positive here:
 * `SelectContentImpl` calls `preventDefault()` on Tab unconditionally, so no user reaches the
 * suppressed region by keyboard, and the region is `aria-hidden`, so no screen-reader rotor
 * reaches it either. That is measured, not assumed: the two assertions below re-measure it on
 * every call, so this helper fails loudly if the premise ever stops holding. axe's own
 * maintainers describe this as a recurring rule-heuristic gap across widget libraries rather
 * than an authoring bug (axe-core #1482, #3430, #4832), and the upstream fix is pending as
 * reka-ui #2922 / PR #2923.
 *
 * THE EXCLUSION IS KEYED ON REKA'S OWN MARKER, not on the rule id, so its scope is the defect's
 * own footprint and cannot outlive it. `hideOthers()` stamps `data-aria-hidden="true"` on
 * exactly what it suppressed; `suppressOthers()` stamps `data-inert-ed` instead. So when
 * upstream lands, this exclusion matches nothing, the whole page is scanned again, and no test
 * here needs editing. Every other rule stays enabled everywhere, and the suppressed region
 * itself is scanned by each surface's own closed-state test.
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

    // The scan itself: every rule, everywhere except the subtree reka suppressed. Mirrors
    // assertNoAccessibilityIssues()'s own severity floor of critical plus serious (its default
    // $level of 1).
    //
    // This reads `violations` only, and that is not the whole gate. The page-side recorder wraps
    // `window.axe.run`, so this call is recorded like any other and its needs-review findings are
    // judged by the afterEach hook above against Tests\Support\AxeIncompleteGate.
    $violations = settledScript(withAxe($page), <<<'JS'
(async () => {
  const result = await window.axe.run({ exclude: [['[data-aria-hidden="true"]']] });

  return result.violations
    .filter((violation) => violation.impact === 'critical' || violation.impact === 'serious')
    .map((violation) => violation.impact + ' ' + violation.id + ': ' + violation.help
      + ' [' + violation.nodes.map((node) => node.target.join(' ')).join(', ') + ']');
})()
JS, AXE_SCAN_TIMEOUT);

    expect($violations)->toBeEmpty(
        "Accessibility issues outside the suppressed region:\n".implode("\n", (array) $violations),
    );

    return $page;
}

/**
 * Every node of `$type` in a wire tree, in document order, walking every slot region and the
 * children.
 *
 * @param  array<string, mixed>  $node
 * @return list<array<string, mixed>>
 */
function findNodesOfType(array $node, string $type): array
{
    $found = ($node['type'] ?? null) === $type ? [$node] : [];

    foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
        foreach ($children as $child) {
            $found = [...$found, ...findNodesOfType($child, $type)];
        }
    }

    return $found;
}

/**
 * The first node of `$type` whose `name` prop is `$name`.
 *
 * `Country::make()` emits `type: "select"` rather than a node of its own, so "the first select on
 * the page" is not a unique description once a country field sits above another select. A test
 * that means one field names it.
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

// Seeders two browser files share. A helper lives here rather than in the file that first needed
// it: under --parallel a worker loads only the files it runs, so a function declared in another
// test file is undefined there.

/**
 * A project with five collaborators, so limit(3) has a genuine overflow of 2,
 * and a known checklist so the item layouts have rows.
 */
function tunersProject(): Project
{
    $project = Project::factory()->create([
        'name' => 'Wire protocol v2',
        'budget' => 125_000,
        'metadata' => ['region' => 'eu-west', 'source' => 'seed', 'retainer_cents' => 450_000],
        // A plain array: the model's cast encodes it. json_encode() here would double-encode and
        // the repeatables would render empty.
        'checklist' => [
            'meta' => ['Owner' => 'Ada'],
            'items' => [
                ['label' => 'Draft the protocol', 'state' => 'Done'],
                ['label' => 'Review with the team', 'state' => 'In progress'],
            ],
        ],
    ]);

    $project->collaborators()->attach(
        User::factory()->count(5)->create()->pluck('id')->all(),
        ['role' => 'member'],
    );

    return $project;
}

function seedThreeBrowserUsers(): void
{
    User::factory()->create(['name' => 'Alice Adams', 'email' => 'alice@example.com', 'created_at' => now()->subDays(3)]);
    User::factory()->create(['name' => 'Bob Brown', 'email' => 'bob@example.com', 'created_at' => now()->subDays(2)]);
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'created_at' => now()->subDay()]);
}

/**
 * The table node's props from a decoded envelope schema.
 *
 * @param  array<string, mixed>  $schema
 * @return array<string, mixed>
 */
function tableProps(array $schema): array
{
    $table = findFirstNodeOfType($schema, 'table');

    expect($table)->not->toBeNull();

    return $table['props'];
}

/**
 * Visit the users page and return the serialized table props.
 *
 * @return array<string, mixed>
 */
function usersTableProps(string $query = ''): array
{
    $captured = [];

    test()->get('/oriel-users'.$query)
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$captured): void {
            $page->component('OrielPage');
            $schema = json_decode(json_encode($page->toArray()['props']['envelope']['schema']), associative: true);
            $captured = tableProps($schema);
        });

    return $captured;
}

/**
 * The Inertia props of a Shop page, decoded to arrays.
 *
 * @return array<string, mixed>
 */
function shopProps(string $url): array
{
    return json_decode(json_encode(test()->get($url)->assertOk()->viewData('page')['props']), associative: true);
}

/**
 * The values a record's action modal opens with: the mount pass naming the action and the record
 * answers its fields with the defaults its `fillForm()` closure read (ADR-0065 amendment).
 *
 * @return array<string, mixed> each field's name to its default
 */
function actionModalFill(string $page, string $action, ?Model $record = null, ?string $region = null): array
{
    $answer = test()->post(rtrim($page, '/').'/'.Oriel\Oriel\Page::REACTIVE_SEGMENT, [
        Oriel\Oriel\Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => $action, ...($record === null ? [] : [Oriel\Oriel\Page::REACTIVE_RECORD_KEY => (string) $record->getKey()]), ...($region === null ? [] : [Oriel\Oriel\Page::REACTIVE_REGION_KEY => $region])],
    ], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => Oriel\Oriel\Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => (string) config('oriel.inertia.page_component'),
    ])->assertOk()->json('props.'.Oriel\Oriel\Page::ACTION_SCOPE_PROP);

    $fill = [];
    $walk = function (array $node) use (&$walk, &$fill): void {
        if (is_string($node['props']['name'] ?? null) && array_key_exists('default', $node['props'])) {
            $fill[$node['props']['name']] = $node['props']['default'];
        }

        foreach ($node['children'] ?? [] as $child) {
            $walk($child);
        }
    };
    $walk($answer);

    return $fill;
}

/**
 * The Inertia props of a partial reload of a Shop page, as the renderer sends it: `$only` names
 * the props, and `$loaded` the withheld nodes it asks for (a lazy manager's table once in view).
 *
 * @param  list<string>  $only
 * @param  list<string>  $loaded
 * @return array<string, mixed>
 */
function shopPartialProps(string $url, array $only, array $loaded = []): array
{
    // Headers on the request alone: withHeaders() would carry them into the test's later requests.
    return test()->getJson($url, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => implode(',', $only),
        'X-Inertia-Partial-Component' => (string) config('oriel.inertia.page_component'),
        ...($loaded === [] ? [] : ['X-Oriel-Loaded' => implode(',', array_map(rawurlencode(...), $loaded))]),
    ])->assertOk()->json('props');
}

/**
 * A lazy relation manager's region with its rows, as it draws once scrolled into view: the
 * first paint withholds the table, and the renderer's follow-up names it as loaded.
 *
 * @return list<array<string, mixed>>
 */
function shopManager(string $url, string $region): array
{
    $first = shopProps($url)['regions'][$region][0]['props'];

    expect($first)->toHaveKey('withheld', 'visible')->not->toHaveKey('rows');

    return shopPartialProps($url, ["regions.{$region}"], [$first['id']])['regions'][$region];
}

/**
 * A lazy widget as it draws after the page: the first paint holds its place with a region, and
 * the deferred request answers it.
 *
 * @return array<string, mixed>
 */
function shopWidget(string $url, string $region = 'widgets-header-0'): array
{
    return shopPartialProps($url, ["regions.{$region}"])['regions'][$region][0];
}

/**
 * The header widget band's members as they draw once loaded: the first paint holds each lazy
 * widget's place with a region, and its deferred request answers it.
 *
 * @return list<array<string, mixed>>
 */
function shopHeaderWidgets(string $url): array
{
    $band = findFirstNodeOfType(shopProps($url)['envelope']['schema'], 'grid')['children'];

    expect(array_column($band, 'type'))->each->toBe('region');

    return array_map(fn (array $node): array => shopWidget($url, $node['props']['name']), $band);
}

/**
 * The header widget band's members after a table state visit, which reloads the envelope with the
 * widgets drawn in it, so they follow the table's search, filters and tab.
 *
 * @return list<array<string, mixed>>
 */
function shopHeaderWidgetsAfterTableVisit(string $url): array
{
    return findFirstNodeOfType(shopPartialProps($url, ['envelope'])['envelope']['schema'], 'grid')['children'];
}

/**
 * The action nodes in a page's header row, beside its heading.
 *
 * @return list<array<string, mixed>>
 */
function shopHeaderActions(string $url): array
{
    return shopProps($url)['envelope']['schema']['children'][0]['children'][1]['children'] ?? [];
}

/**
 * The labels of a list of action nodes, in drawing order.
 *
 * @param  list<array<string, mixed>>  $actions
 * @return list<string>
 */
function hrLabels(array $actions): array
{
    return array_map(fn (array $action): string => $action['props']['label'], $actions);
}

/**
 * Every named field of a wire tree, in drawing order, modals included.
 *
 * @param  array<string, mixed>  $node
 * @return list<string>
 */
function shopFieldNames(array $node): array
{
    $names = is_string($node['props']['name'] ?? null) && ! in_array($node['type'] ?? null, ['table', 'action'], true) ? [$node['props']['name']] : [];

    foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
        foreach ($children as $child) {
            $names = [...$names, ...shopFieldNames($child)];
        }
    }

    return $names;
}

/**
 * Every query $run issues, in order.
 *
 * @return list<QueryExecuted>
 */
function queriesDuring(Closure $run): array
{
    $queries = [];
    $recording = true;
    DB::listen(function (QueryExecuted $query) use (&$queries, &$recording): void {
        if ($recording) {
            $queries[] = $query;
        }
    });

    $run();
    $recording = false;

    return $queries;
}

/**
 * The queries among $queries that read $table, by their SQL.
 *
 * @param  list<QueryExecuted>  $queries
 * @return list<string>
 */
function queriesOn(array $queries, string $table): array
{
    return array_values(array_map(
        fn (QueryExecuted $query): string => $query->sql,
        array_filter($queries, fn (QueryExecuted $query): bool => preg_match('/\bfrom "'.preg_quote($table, '/').'"/', $query->sql) === 1),
    ));
}

/** An axe scan of a large page runs for seconds: the bound of the scan itself, not a wait for anything else. */
const AXE_SCAN_TIMEOUT = 15_000;

/** Talks to the chunk gate service worker (routes/web.php) from the page; resolves to what it holds and has seen. */
const CHUNK_GATE_ASK = <<<'JS'
    const ask = (data) => new Promise((resolve) => {
        const channel = new MessageChannel();
        channel.port1.onmessage = (event) => resolve(event.data);
        navigator.serviceWorker.controller.postMessage(data, [channel.port2]);
    });
    JS;

/**
 * Registers the chunk gate on the current page and has it hold (or, with `block`, fail) every
 * request whose URL contains `$pattern` from now on, in this page and the pages it navigates to.
 * Navigate to the page under test with `['waitUntil' => 'domcontentloaded']`: a held preload
 * holds the load event too.
 *
 * @template T
 *
 * @param  T  $page
 * @return T
 */
function gateChunks($page, string $pattern, string $mode = 'hold')
{
    settledScript($page, '(async () => {'.CHUNK_GATE_ASK.<<<'JS'
        await navigator.serviceWorker.register('/__oriel-chunk-gate.js');
        await navigator.serviceWorker.ready;
        if (!navigator.serviceWorker.controller) {
            await new Promise((resolve) => navigator.serviceWorker.addEventListener('controllerchange', resolve, { once: true }));
        }
        JS.'await ask({ type: "rule", pattern: '.json_encode($pattern).', mode: '.json_encode($mode).' }); return true; })()');

    return $page;
}

/**
 * The chunk gate's record: the URLs it holds now and every URL it has matched.
 *
 * @return array{held: list<string>, seen: list<string>}
 */
function chunkGate($page, ?string $release = null): array
{
    return (array) settledScript($page, '(async () => {'.CHUNK_GATE_ASK.'return ask({ type: '.($release === null ? '"status"' : '"release", pattern: '.json_encode($release)).' }); })()');
}

/**
 * Each labelled field's frame box, and whether it is still the on demand placeholder.
 *
 * @param  list<string>  $labels
 * @return array<string, array{lazy: bool, top: float, height: float, width: float}|null>
 */
function fieldBoxes($page, array $labels): array
{
    return (array) $page->script('((labels) => Object.fromEntries(labels.map((label) => {'.<<<'JS'
            const heading = [...document.querySelectorAll('[data-slot="field-label"]')].find((element) => element.textContent.trim().startsWith(label));
            const frame = heading?.closest('[data-slot="field"]');
            if (!frame) return [label, null];
            const box = frame.getBoundingClientRect();
            return [label, { lazy: frame.hasAttribute('data-oriel-lazy'), top: box.top + window.scrollY, height: box.height, width: box.width }];
        })))
        JS.'('.json_encode($labels).')');
}

/**
 * One axe rule over the page (or a selector within it), experimental rules included: the targets it
 * failed and how many nodes it passed, so a pass is never a rule that matched nothing.
 *
 * @return array{violations: list<string>, passes: int}
 */
function axeRule($page, string $rule, ?string $within = null): array
{
    return (array) settledScript(withAxe($page), '(async () => { const result = await window.axe.run('.($within === null ? 'document' : json_encode($within)).', { runOnly: { type: "rule", values: ['.json_encode($rule).'] } });'
        .' return { violations: result.violations.flatMap((violation) => violation.nodes.map((node) => node.target.join(" "))), passes: result.passes.reduce((total, pass) => total + pass.nodes.length, 0) }; })()', AXE_SCAN_TIMEOUT);
}

/** The computed cursor of the first element matching each selector, null where none matches. */
function cursorsOf($page, array $selectors): array
{
    return (array) $page->script('((selectors) => Object.fromEntries(selectors.map((selector) => { const element = document.querySelector(selector); return [selector, element ? getComputedStyle(element).cursor : null]; })))('.json_encode($selectors).')');
}

/**
 * The first table of the page as Chromium's accessibility tree has it, read through the DevTools
 * protocol rather than inferred from the DOM, so CSS that changes what a screen reader is told (a
 * table drawn display:block, a header row drawn visually hidden) is accounted for: each row's
 * children with their computed role and name, in order.
 *
 * @return list<list<array{role: string, name: string}>>
 */
function accessibleTableRows($page): array
{
    // visit() hands back a pending page that builds its awaitable page on first use, which wraps the Playwright page.
    if ($page instanceof PendingAwaitablePage) {
        $page->script('true');
        $page = (new ReflectionProperty($page, 'waitablePage'))->getValue($page);
    }
    $playwright = (new ReflectionProperty($page, 'page'))->getValue($page);
    $pageGuid = (new ReflectionProperty(Page::class, 'guid'))->getValue($playwright);
    $contextGuid = (new ReflectionProperty(Context::class, 'guid'))->getValue($playwright->context());

    $session = null;
    foreach (Client::instance()->execute($contextGuid, 'newCDPSession', ['page' => ['guid' => $pageGuid]]) as $message) {
        $session ??= $message['result']['session']['guid'] ?? null;
    }

    $nodes = null;
    foreach (Client::instance()->execute((string) $session, 'send', ['method' => 'Accessibility.getFullAXTree']) as $message) {
        $nodes ??= $message['result']['result']['nodes'] ?? null;
    }

    foreach (Client::instance()->execute((string) $session, 'detach') as $message) {
        //
    }

    $byId = array_column((array) $nodes, null, 'nodeId');
    $role = static fn (array $node): string => (string) ($node['role']['value'] ?? '');
    // An ignored node (a generic wrapper, a rowgroup Chromium leaves out) passes its children up.
    $children = static function (array $node) use (&$children, $byId): array {
        $out = [];
        foreach ($node['childIds'] ?? [] as $id) {
            $child = $byId[$id] ?? null;
            if ($child === null) {
                continue;
            }
            array_push($out, ...(($child['ignored'] ?? false) || in_array($child['role']['value'] ?? '', ['rowgroup', 'generic', 'none'], true) ? $children($child) : [$child]));
        }

        return $out;
    };

    $table = collect($byId)->first(fn (array $node): bool => $role($node) === 'table' && ! ($node['ignored'] ?? false));

    expect($table)->not->toBeNull('Chromium exposes no table');

    return array_values(array_map(
        static fn (array $row): array => array_map(static fn (array $cell): array => ['role' => $role($cell), 'name' => trim((string) ($cell['name']['value'] ?? ''))], $children($row)),
        array_filter($children($table), static fn (array $node): bool => $role($node) === 'row'),
    ));
}

/**
 * Makes Laravel's CSRF middleware really run in a feature test. Laravel 13 disables the check for
 * the whole testing environment (PreventRequestForgery::runningUnitTests()), and Pest's browser
 * server runs the kernel in-process, so both Pest layers sit inside that exemption and an endpoint
 * could ship green while 419ing on every real click. Binding a subclass that reports it is not
 * running unit tests re-enables the check for one request. It proves the endpoint's requirement,
 * never the renderer's compliance, which its own suite and live verification cover. A test that
 * must keep the Sec-Fetch-Site short-circuit out of the way sends `Sec-Fetch-Site: cross-site`, so
 * the token alone decides.
 */
function enforceCsrf(): void
{
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
}

/** The X-XSRF-TOKEN header Inertia's client sets from its cookie: the encrypted, prefixed session token, which Laravel decrypts before comparing. */
function withCsrfToken(): void
{
    test()->startSession();

    $encrypter = app('encrypter');

    test()->withHeader('X-XSRF-TOKEN', $encrypter->encrypt(CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token(), false));
}

function fieldControl(string $label, string $control = 'input'): string
{
    return '[data-slot="field"]:has(label:text-is("'.$label.'")) '.$control;
}

function seedThreeTableProjects(): void
{
    foreach ([
        ['name' => 'Alpha', 'code' => 'AL-01', 'status' => 'active', 'due_date' => '2026-11-01', 'budget' => 1000, 'description' => 'The first project'],
        ['name' => 'Bravo', 'code' => 'BR-02', 'status' => 'planned', 'due_date' => '2026-12-01', 'budget' => 4000, 'description' => 'The second project'],
        ['name' => 'Charlie', 'code' => 'CH-03', 'status' => 'done', 'due_date' => '2027-01-01', 'budget' => 2500, 'description' => 'The third project'],
    ] as $attributes) {
        Project::factory()->create($attributes);
    }
}

/** The first recorded body that carries the given form key, raw and decoded. */
function submittedBodyWithKey(mixed $page, string $key): array
{
    $raw = collect($page->script('window.__orielBodies'))
        ->first(fn (mixed $body): bool => is_string($body) && json_validate($body)
            && is_array(json_decode($body, true))
            && array_key_exists($key, json_decode($body, true)));

    expect($raw)->toBeString();

    return ['raw' => $raw, 'decoded' => json_decode($raw, true)];
}

function seedDeferredFormDemo(): Project
{
    return Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'active', 'budget' => 120000]);
}

/**
 * The input a label names, as an explicit selector: Oriel's inputs are keyed by `useId()`, not by
 * name.
 */
function inputByLabel(mixed $page, string $label): string
{
    $id = $page->script('(() => { const l = Array.from(document.querySelectorAll("label")).find((el) => el.textContent.replace(/\*/g, "").trim() === '.json_encode($label).'); return l ? l.htmlFor : null; })()');

    return '[id="'.$id.'"]';
}

/**
 * Requests whose URL carries the given fragment, over both transports.
 */
function requestsCarrying(string $fragment): string
{
    $needle = json_encode($fragment);

    return <<<JS
    (function () {
        var hits = window.performance.getEntriesByType('resource').filter(function (e) {
            return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
                && decodeURIComponent(e.name).indexOf({$needle}) !== -1;
        });

        return hits.length > 0 ? 'yes' : 'no';
    })()
    JS;
}

/**
 * A simple table and a cursor table on one page. The property under test is the page key each
 * control writes, read off the address bar the visit leaves, beside the rows that come back for
 * it.
 */
function seedPaginationModesDemo(): void
{
    $project = Project::factory()->create(['name' => 'Anchor project', 'status' => 'active', 'budget' => 1000]);

    foreach (range(2, 12) as $n) {
        Project::factory()->create(['name' => sprintf('Ledger %02d', $n), 'status' => 'planned', 'budget' => $n * 1000]);
    }

    foreach (range(1, 8) as $n) {
        Task::factory()->create(['project_id' => $project->id, 'title' => "Step {$n}", 'done' => false]);
    }
}

/**
 * @param  array<string, string>  $headers
 * @return array<string, string>
 */
function inertiaHeaders(array $headers = []): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        ...$headers,
    ];
}
