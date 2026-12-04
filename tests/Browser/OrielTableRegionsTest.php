<?php

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Notifications\Notification;
use Symfony\Component\HttpFoundation\Response;

/**
 * A table's own regions, a filter placed in one, the saved view shortcut bar, the chrome bags
 * and the column state the session keeps. Placement is a geometry claim, so the regions are
 * asserted by painted position; the shortcut, the placed filter's Apply and the column save are
 * things the client does, so their requests are asserted. The CSRF-bearing column save cannot be
 * proven by either Pest layer, so it is clicked live.
 */
const TR_URL = '/oriel-table-regions';

function seedTableRegionsCrew(): void
{
    User::factory()->create(['name' => 'Ada Admin', 'role' => 'admin']);
    User::factory()->create(['name' => 'Bea Admin', 'role' => 'admin']);
    User::factory()->create(['name' => 'Cal Member', 'role' => 'member']);
    User::factory()->create(['name' => 'Dee Member', 'role' => 'member']);
}

/** Records every XHR and fetch, each done a task after it settles. */
function recordTableRegionsRequests(mixed $page): void
{
    $page->script(<<<'JS'
        (function () {
            window.__trSent = [];
            var open = XMLHttpRequest.prototype.open;
            var send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) {
                this.__trEntry = { method: String(method).toUpperCase(), url: String(url), body: null, done: false };
                return open.apply(this, arguments);
            };
            XMLHttpRequest.prototype.send = function (body) {
                var entry = this.__trEntry;
                entry.body = typeof body === 'string' ? body : null;
                window.__trSent.push(entry);
                this.addEventListener('loadend', function () { entry.status = this.status; setTimeout(function () { entry.done = true; }, 0); });
                return send.call(this, body);
            };
            var fetchImpl = window.fetch;
            window.fetch = function (input, init) {
                var entry = { method: String((init && init.method) || 'GET').toUpperCase(), url: String(typeof input === 'string' ? input : input.url), body: init && typeof init.body === 'string' ? init.body : null, done: false };
                window.__trSent.push(entry);
                return fetchImpl.call(this, input, init).finally(function () { setTimeout(function () { entry.done = true; }, 0); });
            };
        })()
    JS);
}

/** The painted box of each region and the chrome it sits between. */
const TR_GEOMETRY = <<<'JS'
    (() => {
        const box = (selector) => {
            const el = document.querySelector(selector);
            if (!el) return null;
            const r = el.getBoundingClientRect();
            return { top: Math.round(r.top), bottom: Math.round(r.bottom), left: Math.round(r.left), right: Math.round(r.right) };
        };
        return {
            toolbar: box('[data-slot="table-toolbar"]'),
            start: box('[data-region="toolbar-start"]'),
            end: box('[data-region="toolbar-end"]'),
            search: box('[data-slot="table-search"]'),
            manager: box('[data-slot="table-column-manager-trigger"]'),
            shortcuts: box('[data-slot="table-saved-view-shortcuts"]'),
            above: box('[data-region="above-content"]'),
            table: box('table'),
            below: box('[data-region="below-content"]'),
            pagination: box('[data-slot="table-pagination"]'),
            footer: box('[data-region="footer"]'),
        };
    })()
JS;

it('paints the toolbar regions at the two ends of the search row and the others in content order', function (): void {
    seedTableRegionsCrew();

    // Wide enough that the row cannot wrap: beside the sidebar 1280 leaves it 13px of slack.
    $page = resizeAndSettle(withoutMotion(visit(TR_URL)->inLightMode()), 1440)
        ->assertSee('Synced nightly from the directory.');

    $g = $page->script(TR_GEOMETRY);

    // The toolbar row: the start region first, the end region last, both on the search's line.
    expect($g['start']['left'])->toBeLessThan($g['search']['left'])
        ->and($g['start']['top'])->toBeLessThan($g['search']['bottom'])
        ->and($g['start']['bottom'])->toBeGreaterThan($g['search']['top'])
        ->and($g['end']['left'])->toBeGreaterThanOrEqual($g['manager']['right'])
        ->and(abs($g['end']['right'] - $g['toolbar']['right']))->toBeLessThanOrEqual(1)
        ->and($g['end']['top'])->toBeLessThan($g['search']['bottom'])
        ->and($g['end']['bottom'])->toBeGreaterThan($g['search']['top']);

    // Then down the page: the shortcut bar and above-content between the toolbar and the records,
    // below-content between the records and the pagination, the footer last.
    expect($g['shortcuts']['top'])->toBeGreaterThanOrEqual($g['toolbar']['bottom'])
        ->and($g['above']['top'])->toBeGreaterThanOrEqual($g['shortcuts']['bottom'])
        ->and($g['table']['top'])->toBeGreaterThanOrEqual($g['above']['bottom'])
        ->and($g['below']['top'])->toBeGreaterThanOrEqual($g['table']['bottom'])
        ->and($g['pagination']['top'])->toBeGreaterThanOrEqual($g['below']['bottom'])
        ->and($g['footer']['top'])->toBeGreaterThanOrEqual($g['pagination']['bottom']);

    $page->assertNoAccessibilityIssues();
});

it('keeps the end region trailing when the toolbar wraps at a phone width', function (): void {
    seedTableRegionsCrew();

    $page = resizeAndSettle(withoutMotion(visit(TR_URL)->inLightMode()), 390)
        ->assertSee('Synced nightly from the directory.');
    $g = $page->script(TR_GEOMETRY);

    // The row wrapped: the start region, the full-width search and the trailing group each take a
    // line, and the end region stays at the end edge of the last.
    expect($g['start']['bottom'])->toBeLessThanOrEqual($g['search']['top'])
        ->and($g['end']['top'])->toBeGreaterThanOrEqual($g['search']['bottom'])
        ->and(abs($g['end']['right'] - $g['toolbar']['right']))->toBeLessThanOrEqual(1)
        ->and($page->script('document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    $page->assertNoAccessibilityIssues();
});

it('applies a shortcut view by its address and marks it current', function (): void {
    seedTableRegionsCrew();

    $page = withoutMotion(visit(TR_URL)->inLightMode());
    recordTableRegionsRequests($page);

    $page->assertAttribute('[data-slot="table-saved-view-shortcut"] >> text=Admins', 'href', TR_URL.'?view=admins')
        ->click('[data-slot="table-saved-view-shortcut"] >> text=Admins');

    eventually(fn () => expect($page->script('window.__trSent.some((r) => r.method === "GET" && r.url.includes("view=admins") && r.done)'))->toBeTrue());

    $page->assertAttribute('[data-slot="table-saved-view-shortcut"] >> text=Admins', 'aria-current', 'true')
        ->assertSee('Bea Admin')
        ->assertDontSee('Cal Member')
        ->assertNoAccessibilityIssues();
});

it('stages the placed filter until its own Apply, then applies it through the table', function (): void {
    seedTableRegionsCrew();

    $page = withoutMotion(visit(TR_URL)->inLightMode());
    recordTableRegionsRequests($page);

    $page->click('[data-region="toolbar-start"] [data-slot="table-filter-role"] [role="combobox"]')
        ->click('[role="option"] >> text=Member')
        ->assertSeeIn('[data-region="toolbar-start"] [role="combobox"]', 'Member');

    // Staged, which the control now showing Member settles: nothing filtered was sent, and the
    // rows still include an admin.
    expect($page->script('window.__trSent.some((r) => decodeURIComponent(r.url).includes("filter[role]"))'))->toBeFalse();

    $page->assertSee('Ada Admin')
        ->click('[data-region="toolbar-start"] [data-slot="table-filters-apply"]');

    eventually(fn () => expect($page->script('window.__trSent.some((r) => r.method === "GET" && decodeURIComponent(r.url).includes("filter[role][value]=member") && r.done)'))->toBeTrue());

    $page->assertSee('Cal Member')
        ->assertDontSee('Ada Admin')
        ->assertNoAccessibilityIssues();
});

it('posts the reader\'s column layout to the page and draws it again on the next visit', function (): void {
    seedTableRegionsCrew();

    $page = withoutMotion(visit(TR_URL)->inLightMode());
    recordTableRegionsRequests($page);

    $page->click('[data-slot="table-column-manager-trigger"]')
        ->click('[aria-label="Toggle Email"]')
        ->click('[data-slot="table-column-manager-apply"]');

    eventually(fn () => expect($page->script('window.__trSent.filter((r) => r.method === "POST" && r.url.endsWith("/_oriel/columns/crew") && r.done).length'))->toBe(1));

    $body = json_decode($page->script('window.__trSent.find((r) => r.method === "POST").body'), true);

    expect($body['columns']['hidden'])->toEqualCanonicalizing(['email', 'created_at'])
        ->and($page->script('Object.keys(localStorage).some((key) => key.startsWith("oriel:columns:"))'))->toBeFalse();

    // The session holds it, so a fresh visit draws the table without the column.
    $page->refresh()
        ->assertSee('Ada Admin')
        ->assertScript('document.querySelectorAll(\'th[data-oriel-col-key="email"]\').length', 0)
        ->assertScript('document.querySelectorAll(\'th[data-oriel-col-key="name"]\').length', 1)
        ->assertScript('document.querySelectorAll(\'th[data-oriel-col-key="role"]\').length', 1)
        ->assertScript('document.querySelectorAll(\'th[data-oriel-col-key="created_at"]\').length', 0);
});

/** Puts a refusal in front of this page's column save: the page has no gate of its own, so the test names the 403 (carrying the toast in the answer's inline bag, as core's own write answers do, when the server speaks) for that one route. */
function refuseTableRegionsColumnSave(?Notification $toast = null): void
{
    $route = collect(Route::getRoutes()->getRoutes())->first(fn (LaravelRoute $route): bool => $route->uri() === 'oriel-table-regions/_oriel/columns/{orielTable}/{orielRegion?}');

    // Route::middleware() casts to strings, so the closure goes in through the action, as a controller's middleware does.
    $route->setAction([...$route->getAction(), 'middleware' => [...$route->middleware(), function (Request $request, Closure $next) use ($toast): Response {
        return $toast === null ? abort(403) : response()->json(['oriel' => ['notifications' => [$toast->toArray()]]], 403);
    }]]);
}

const TR_TOASTS = '[...document.querySelectorAll(\'[data-sonner-toast]\')].map((toast) => toast.textContent.trim())';

// D37: the column save speaks through the shared write failure function, as the cell edit and the reorder do. The unit tests prove the toast calls; the browser proves the answer the client decoded and the toast it drew.
it('says the refusal string when the column save is answered 403, and not the generic failure', function (string $mode) {
    seedTableRegionsCrew();
    refuseTableRegionsColumnSave();

    $page = withoutMotion(visit(TR_URL)->{$mode}());
    recordTableRegionsRequests($page);

    $page->click('[data-slot="table-column-manager-trigger"]')
        ->click('[aria-label="Toggle Email"]')
        ->click('[data-slot="table-column-manager-apply"]');

    eventually(fn () => expect($page->script('window.__trSent.filter((r) => r.method === "POST" && r.url.endsWith("/_oriel/columns/crew") && r.done).map((r) => r.status)'))->toBe([403]));
    eventually(fn () => expect($page->script(TR_TOASTS))->toBe(['You are not allowed to make that change.']));

    expect($page->script('document.getElementById("inertia-error-dialog")'))->toBeNull();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

it('shows the server\'s own toast alone when the refused column save carries one', function (string $mode) {
    seedTableRegionsCrew();
    refuseTableRegionsColumnSave(Notification::make()->title('Layouts are locked this season')->warning());

    $page = withoutMotion(visit(TR_URL)->{$mode}());
    recordTableRegionsRequests($page);

    $page->click('[data-slot="table-column-manager-trigger"]')
        ->click('[aria-label="Toggle Email"]')
        ->click('[data-slot="table-column-manager-apply"]');

    eventually(fn () => expect($page->script('window.__trSent.filter((r) => r.method === "POST" && r.url.endsWith("/_oriel/columns/crew") && r.done).map((r) => r.status)'))->toBe([403]));
    eventually(fn () => expect($page->script(TR_TOASTS))->toBe(['Layouts are locked this season']));

    expect($page->script('document.getElementById("inertia-error-dialog")'))->toBeNull();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);
