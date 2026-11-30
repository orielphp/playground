<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;
use App\Support\DemoNotifiable;
use Oriel\Oriel\Actions\SealedArguments;
use Oriel\Oriel\Notifications\Notification;

// The fixture page app/Pages/OrielCallRoutePage.php: what only a browser proves about the actions
// Oriel runs itself (ADR-0170) and the v5 action features the showcase draws nowhere. What the
// server answers is core's tests (ActionCallTest, FieldAffixActionsTest, the notification tests).

/** The value of the input labelled $label, read in the page. */
const CALL_ROUTE_VALUE = '[...document.querySelectorAll(\'[data-slot="field"]\')].find((node) => node.querySelector("label")?.textContent.trim() === "%s").querySelector("input").value';

/** Records every POST: its path, its query and its decoded JSON body. */
const CALL_ROUTE_POSTS = <<<'JS'
    (() => {
        window.__callPosts = [];
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) { this.__call = { method: String(method).toUpperCase(), url: new URL(String(url), location.href) }; return open.apply(this, arguments); };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__call && this.__call.method === 'POST') {
                let data = null;
                try { data = JSON.parse(body); } catch (e) {}
                window.__callPosts.push({ path: this.__call.url.pathname, search: this.__call.url.search, body: data });
            }
            return send.apply(this, arguments);
        };
    })()
JS;

function callRouteValue(string $label): string
{
    return sprintf(CALL_ROUTE_VALUE, $label);
}

it('writes the note from the code field\'s suffix, prefix and hint actions, the two affix buttons in the field\'s affix row at either end of the input', function (string $mode) {
    $page = withoutMotion(visit('/oriel-call-route')->{$mode}())->assertSee('Field actions');
    $note = callRouteValue('Note');

    $page->click('button:has-text("Generate note")');
    eventually(fn () => expect($page->script($note))->toBe('generated'));
    $page->click('button:has-text("Clear note")');
    eventually(fn () => expect($page->script($note))->toBe('cleared'));
    $page->click('button:has-text("Suggest note")');
    eventually(fn () => expect($page->script($note))->toBe('suggested'));

    $boxes = $page->script(<<<'JS'
        (() => {
            const field = [...document.querySelectorAll('[data-slot="field"]')].find((node) => node.querySelector('label')?.textContent.trim() === 'Code');
            const box = (node) => { const rect = node.getBoundingClientRect(); return { left: rect.left, right: rect.right, top: rect.top, bottom: rect.bottom }; };
            return {
                group: box(field.querySelector('[data-slot="affixes"]')),
                input: box(field.querySelector('input')),
                prefix: box(field.querySelector('[data-slot="affix-prefix-actions"] button')),
                suffix: box(field.querySelector('[data-slot="affix-suffix-actions"] button')),
            };
        })()
    JS);

    expect($boxes['prefix']['right'])->toBeLessThanOrEqual($boxes['input']['left'] + 1)
        ->and($boxes['suffix']['left'])->toBeGreaterThanOrEqual($boxes['input']['right'] - 1)
        ->and($boxes['prefix']['left'])->toBeGreaterThanOrEqual($boxes['group']['left'] - 1)
        ->and($boxes['suffix']['right'])->toBeLessThanOrEqual($boxes['group']['right'] + 1)
        ->and($boxes['prefix']['top'])->toBeGreaterThanOrEqual($boxes['group']['top'] - 1)
        ->and($boxes['suffix']['bottom'])->toBeLessThanOrEqual($boxes['group']['bottom'] + 1);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

it('fires a toast action\'s dispatch() as a window event with its data', function () {
    $page = withoutMotion(visit('/oriel-call-route')->inLightMode())->assertSee('Page actions');
    $page->script('window.__heard = []; window.addEventListener("report-refreshed", (event) => window.__heard.push(event.detail));');

    $page->click('button:has-text("Send toast")')
        ->assertSeeIn('[data-sonner-toast]', 'Report ready')
        ->click('[data-sonner-toast] button:has-text("Refresh")');

    eventually(fn () => expect($page->script('window.__heard'))->toBe([['report' => 7]]));
    $page->assertNoJavaScriptErrors();
});

it('posts a toast action\'s postToUrl() with the CSRF header, and the server follows it to the url', function () {
    $demo = User::factory()->create(['email' => DemoNotifiable::EMAIL]);
    Notification::make()->title('Backup finished')->sendToDatabase($demo);
    $page = withoutMotion(visit('/oriel-call-route')->inLightMode())->assertSee('Page actions');

    $page->click('button:has-text("Send toast")')->assertSeeIn('[data-sonner-toast]', 'Report ready');
    $page->script(<<<'JS'
        (() => {
            window.__toastPosts = [];
            const open = XMLHttpRequest.prototype.open;
            const header = XMLHttpRequest.prototype.setRequestHeader;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) { this.__toast = { method: String(method).toUpperCase(), path: new URL(String(url), location.href).pathname, xsrf: false }; return open.apply(this, arguments); };
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) { if (this.__toast && String(name).toLowerCase() === 'x-xsrf-token' && value !== '') this.__toast.xsrf = true; return header.apply(this, arguments); };
            XMLHttpRequest.prototype.send = function () { if (this.__toast && this.__toast.method === 'POST') window.__toastPosts.push(this.__toast); return send.apply(this, arguments); };
        })()
    JS);

    $page->click('[data-sonner-toast] button:has-text("Mark all read")');

    eventually(fn () => expect($page->script('window.__toastPosts'))->toBe([['method' => 'POST', 'path' => '/oriel-notifications/read-all', 'xsrf' => true]]));
    eventually(fn () => expect($demo->notifications()->whereNull('read_at')->count())->toBe(0));
});

it('downloads a same origin url action\'s file without leaving the page or drawing Inertia\'s error dialog', function () {
    $page = withoutMotion(visit('/oriel-call-route')->inLightMode())->assertSee('Page actions');
    $page->script('window.__stayed = true;');

    $page->click('a:has-text("Download example"), button:has-text("Download example")');

    // The download's own request answers a file, so the page stays: the marker survives and no error frame is drawn.
    eventually(fn () => expect($page->script('performance.getEntriesByType("resource").filter((entry) => entry.name.includes("/import/import/example")).length'))->toBeGreaterThan(0));
    expect($page->script('window.__stayed === true && location.pathname'))->toBe('/oriel-call-route')
        ->and($page->script('document.querySelectorAll("iframe").length'))->toBe(0);
});

it('follows an off origin url action with a full page load', function () {
    $page = withoutMotion(visit('/oriel-call-route')->inLightMode())->assertSee('Page actions');
    $origin = $page->script('location.origin');
    $page->script('window.__stayed = true;');

    $page->click('a:has-text("Other origin"), button:has-text("Other origin")');

    eventually(fn () => expect($page->script('location.origin'))->not->toBe($origin));
    expect($page->script('location.pathname'))->toBe('/oriel-check')
        ->and($page->script('window.__stayed === undefined'))->toBeTrue();
});

it('paints the primary menu item in the primary colour at a contrast axe passes', function (string $mode) {
    Project::factory()->create(['name' => 'Apollo']);
    $page = withoutMotion(visit('/oriel-call-route')->{$mode}())->assertSee('Apollo');

    $page->click('[data-slot="table-body"] tr:has-text("Apollo") [data-slot="dropdown-menu-trigger"]');
    $page->assertVisible('[role="menuitem"]:has-text("Feature")');

    $colors = $page->script(<<<'JS'
        (() => {
            const feature = [...document.querySelectorAll('[role="menuitem"]')].find((node) => node.textContent.includes('Feature'));
            const archive = [...document.querySelectorAll('[role="menuitem"]')].find((node) => node.textContent.includes('Archive'));
            const probe = document.createElement('span');
            probe.style.color = 'var(--primary)';
            document.body.append(probe);
            const primary = getComputedStyle(probe).color;
            probe.remove();
            return { feature: getComputedStyle(feature).color, archive: getComputedStyle(archive).color, primary };
        })()
    JS);

    expect($colors['feature'])->toBe($colors['primary'])
        ->and(axeRule($page, 'color-contrast', '[role="menu"]')['violations'])->toBe([]);

    // The positive control, in light only: the default theme's dark primary is the foreground itself.
    if ($mode === 'inLightMode') {
        expect($colors['archive'])->not->toBe($colors['primary']);
    }
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

it('keeps a confirmation open with its toast when before() halts, and closes it when the action runs', function () {
    $halted = Project::factory()->create(['name' => 'Halted', 'status' => 'active']);
    $apollo = Project::factory()->create(['name' => 'Apollo', 'status' => 'active']);
    $page = withoutMotion(visit('/oriel-call-route')->inLightMode())->assertSee('Halted');

    $page->click('[data-slot="table-body"] tr:has-text("Halted") [data-slot="dropdown-menu-trigger"]')
        ->click('[role="menuitem"] >> text=Archive');
    awaitDialogOpen($page)->click('[role="alertdialog"] button:has-text("Confirm")');

    $page->assertSeeIn('[data-sonner-toast][data-type="error"]', 'This project cannot be archived')
        ->assertVisible('[role="alertdialog"]')
        ->assertNoAccessibilityIssues();
    expect($halted->fresh()->status)->toBe('active');

    $page->keys('[role="alertdialog"]', 'Escape');
    awaitDialogClosed($page)
        ->click('[data-slot="table-body"] tr:has-text("Apollo") [data-slot="dropdown-menu-trigger"]')
        ->click('[role="menuitem"] >> text=Archive');
    awaitDialogOpen($page)->click('[role="alertdialog"] button:has-text("Confirm")');
    awaitDialogClosed($page);

    eventually(fn () => expect($apollo->fresh()->status)->toBe('archived'));
});

it('opens a link\'s action with its tableActionArguments and posts them sealed on confirm', function () {
    $project = Project::factory()->create(['name' => 'Apollo']);
    $page = withoutMotion(visit("/oriel-call-route?tableAction=tag&tableActionRecord={$project->id}&tableActionArguments%5Blabel%5D=urgent")->inLightMode());
    $page->script(CALL_ROUTE_POSTS);

    awaitDialogOpen($page)->click('[role="alertdialog"] button:has-text("Confirm")');
    awaitDialogClosed($page);

    eventually(fn () => expect($project->fresh()->description)->toBe('Tagged urgent'));

    $posts = (array) $page->script('window.__callPosts');

    expect($posts)->toHaveCount(1)
        ->and($posts[0]['path'])->toBe("/oriel-call-route/_oriel/call/tag/{$project->id}")
        ->and($posts[0]['body'])->toHaveKey(SealedArguments::REQUEST_KEY);
});

it('runs a column\'s cell action closure on its row from a click on the cell', function () {
    $project = Project::factory()->create(['name' => 'Apollo']);
    $page = withoutMotion(visit('/oriel-call-route')->inLightMode())->assertSee('Apollo');
    $page->script(CALL_ROUTE_POSTS);

    $page->click('[data-slot="table-body"] tr:has-text("Apollo") td:has-text("Apollo") button, [data-slot="table-body"] tr:has-text("Apollo") td:has-text("Apollo") a');

    eventually(fn () => expect($project->fresh()->name)->toBe('Apollo (renamed)'));
    $page->assertSee('Apollo (renamed)');

    expect(array_column((array) $page->script('window.__callPosts'), 'path'))->toBe(["/oriel-call-route/_oriel/call/rename/{$project->id}"]);
});
