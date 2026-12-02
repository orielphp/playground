<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;
use App\Support\DemoNotifiable;
use Oriel\Oriel\Actions\SealedArguments;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;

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

    // The link's label merged over the action's own arguments, its tone kept: the heading reads both.
    awaitDialogOpen($page)->assertSeeIn('[role="alertdialog"]', 'Tag Apollo as urgent (plain)')
        ->click('[role="alertdialog"] button:has-text("Confirm")');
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

it('runs a page form section\'s header action, which sets another field, through the form\'s reactive pass', function () {
    $page = withoutMotion(visit('/oriel-call-route')->inLightMode())->assertSee('Note tools');
    $page->script(CALL_ROUTE_POSTS);

    $page->click('button:has-text("Stamp note")');

    eventually(fn () => expect($page->script(callRouteValue('Note')))->toBe('stamped'));
    // A closure writing the form's state runs in the reactive pass, which answers the new state.
    expect(array_column((array) $page->script('window.__callPosts'), 'path'))->toBe(['/oriel-call-route/_oriel/reactive']);
});

it('posts a row\'s postToUrl() to that row\'s own url with the CSRF header once its confirmation is accepted', function () {
    $apollo = Project::factory()->create(['name' => 'Apollo', 'status' => 'active']);
    $borealis = Project::factory()->create(['name' => 'Borealis', 'status' => 'active']);
    $page = withoutMotion(visit('/oriel-call-route')->inLightMode())->assertSee('Borealis');
    $page->script(<<<'JS'
        (() => {
            window.__pinPosts = [];
            const open = XMLHttpRequest.prototype.open;
            const header = XMLHttpRequest.prototype.setRequestHeader;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) { this.__pin = { method: String(method).toUpperCase(), path: new URL(String(url), location.href).pathname, xsrf: false }; return open.apply(this, arguments); };
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) { if (this.__pin && String(name).toLowerCase() === 'x-xsrf-token' && value !== '') this.__pin.xsrf = true; return header.apply(this, arguments); };
            XMLHttpRequest.prototype.send = function () { if (this.__pin && this.__pin.method === 'POST') window.__pinPosts.push(this.__pin); return send.apply(this, arguments); };
        })()
    JS);

    $page->click('[data-slot="table-body"] tr:has-text("Borealis") button:has-text("Pin")');
    awaitDialogOpen($page)->assertNoAccessibilityIssues()->click('[role="alertdialog"] button:has-text("Confirm")');

    eventually(fn () => expect($page->script('window.__pinPosts'))->toBe([['method' => 'POST', 'path' => "/oriel-call-route/pin/{$borealis->id}", 'xsrf' => true]]));
    eventually(fn () => expect($borealis->fresh()->status)->toBe('pinned'));
    expect($apollo->fresh()->status)->toBe('active');
});

it('draws a row action its authorization refuses disabled, naming the refusal on hover and on focus, and scans clean', function (string $mode) {
    Project::factory()->create(['name' => 'Locked']);
    Project::factory()->create(['name' => 'Open']);
    $page = withoutMotion(visit('/oriel-call-route')->{$mode}())->assertSee('Locked');
    $locked = '[data-slot="table-body"] tr:has-text("Locked") button[aria-disabled="true"]';

    expect($page->script('document.querySelector(\'[data-slot="table-body"] tr[data-oriel-row-key] button[aria-disabled="true"]\') !== null'))->toBeTrue()
        // The positive control: the open row's Lock is enabled.
        ->and($page->script('[...document.querySelectorAll(\'[data-slot="table-body"] tr\')].find((row) => row.textContent.includes("Open")).querySelector("button[aria-disabled]")'))->toBeNull();

    $page->hover($locked)->assertSeeIn('[data-slot="tooltip-content"]', 'A locked project stays as it is');
    $page->assertNoAccessibilityIssues();

    // Escape closes the tooltip, so the focus below opens it afresh.
    $page->keys($locked, 'Escape');
    $page->assertMissing('[data-slot="tooltip-content"]');
    // A keyboard reader reaches it with Tab from the row's last control before it, the Rename cell action.
    $page->keys('[data-slot="table-body"] tr:has-text("Locked") [data-slot="table-cell-action"] button', 'Tab');
    expect($page->script('document.activeElement?.getAttribute("aria-disabled")'))->toBe('true');
    $page->assertSeeIn('[data-slot="tooltip-content"]', 'A locked project stays as it is');
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

it('toasts an action\'s refusal under authorizationNotification() and a rate limit\'s on the second click', function () {
    $page = withoutMotion(visit('/oriel-call-route')->inLightMode())->assertSee('Guarded actions');

    $page->click('button:has-text("Told")')
        ->assertSeeIn('[data-sonner-toast]', 'Only an editor may export');

    $page->click('button:has-text("Limited")')
        ->assertSeeIn('[data-sonner-toast][data-type="success"]', 'Sent once');
    $page->click('button:has-text("Limited")')
        ->assertSee('Too many attempts')
        ->assertNoAccessibilityIssues();
});

it('warns how many of the selection a bulk delete deleted, and clears the selection after it', function () {
    Project::factory()->create(['name' => 'Kept']);
    $gone = Project::factory()->create(['name' => 'Gone']);
    $page = withoutMotion(visit('/oriel-call-route')->inLightMode())->assertSee('Gone');

    $page->click('[data-slot="table-select-page"]')
        ->assertSeeIn('[data-slot="table-selection-count"]', '2 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('[role="menuitem"]:has-text("Delete selected")');
    awaitDialogOpen($page)->click('[role="alertdialog"] button:has-text("Delete")');

    $page->assertSeeIn('[data-sonner-toast][data-type="warning"]', 'Deleted 1 of 2')
        ->assertMissing('[data-slot="table-selection-count"]')
        ->assertNoAccessibilityIssues();
    expect(Project::query()->find($gone->id))->toBeNull();
});

it('keeps a bulk menu item\'s confirmation open with its toast when before() halts', function () {
    $halted = Project::factory()->create(['name' => 'Halted', 'status' => 'active']);
    Project::factory()->create(['name' => 'Other', 'status' => 'active']);
    $page = withoutMotion(visit('/oriel-call-route')->inLightMode())->assertSee('Halted');

    $page->click('[data-slot="table-select-page"]')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('[role="menuitem"]:has-text("More")')
        ->click('[role="menuitem"]:has-text("Purge")');
    awaitDialogOpen($page)->click('[role="alertdialog"] button:has-text("Confirm")');

    $page->assertSeeIn('[data-sonner-toast][data-type="error"]', 'A halted project cannot be purged')
        ->assertVisible('[role="alertdialog"]')
        ->assertNoAccessibilityIssues();
    expect($halted->fresh()->status)->toBe('active');
});

it('paints the affix row as one bordered box, the input borderless inside it with a divider beside each affix and the focus ring on the box, and the hint action as a primary link', function (string $mode) {
    $page = withoutMotion(visit('/oriel-call-route')->{$mode}())->assertSee('Field actions');
    $paint = <<<'JS'
        (() => {
            const field = [...document.querySelectorAll('[data-slot="field"]')].find((node) => node.querySelector('label')?.textContent.trim() === 'Code');
            const style = (node) => getComputedStyle(node);
            const probe = document.createElement('span');
            probe.style.color = 'var(--primary)';
            document.body.append(probe);
            const primary = getComputedStyle(probe).color;
            probe.remove();
            const hint = [...field.querySelectorAll('button')].find((node) => node.textContent.includes('Suggest note'));
            return {
                box: style(field.querySelector('[data-slot="affixes"]')).borderTopWidth,
                boxShadow: style(field.querySelector('[data-slot="affixes"]')).boxShadow,
                input: style(field.querySelector('input')).borderTopWidth,
                prefixDivider: style(field.querySelector('[data-slot="affix-prefix-region"]')).borderInlineEndWidth,
                suffixDivider: style(field.querySelector('[data-slot="affix-suffix-region"]')).borderInlineStartWidth,
                hintVariant: hint.dataset.variant,
                hintColor: style(hint).color,
                primary,
            };
        })()
    JS;

    $before = $page->script($paint);

    expect($before['box'])->toBe('1px')
        ->and($before['input'])->toBe('0px')
        ->and($before['prefixDivider'])->toBe('1px')
        ->and($before['suffixDivider'])->toBe('1px')
        ->and($before['hintVariant'])->toBe('link')
        ->and($before['hintColor'])->toBe($before['primary']);

    $page->click('[data-slot="field"]:has(label:text-is("Code")) input');

    eventually(fn () => expect($page->script($paint)['boxShadow'])->not->toBe($before['boxShadow']));

    $page->assertNoAccessibilityIssues();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

it('draws a confirmation at v5\'s md width, and at its own modalWidth() when it names one', function () {
    Project::factory()->create(['name' => 'Apollo', 'status' => 'active']);
    $page = withoutMotion(visit('/oriel-call-route')->inLightMode());
    resizeAndSettle($page, 1400);
    $width = "Math.round(document.querySelector('[role=\"alertdialog\"]').getBoundingClientRect().width)";
    $rem = (float) $page->script('parseFloat(getComputedStyle(document.documentElement).fontSize)');

    foreach (['Archive' => 28, 'Tag' => 42] as $action => $rems) {
        $page->click('[data-slot="table-body"] tr:has-text("Apollo") [data-slot="dropdown-menu-trigger"]')
            ->click("[role=\"menuitem\"] >> text={$action}");
        awaitDialogOpen($page);
        // md is 28rem and 2xl 42rem, as v5's Width enum.
        expect($page->script($width))->toBe((int) round($rems * $rem));
        $page->keys('[role="alertdialog"]', 'Escape');
        awaitDialogClosed($page);
    }
});

// A page form section's header action whose closure reads the typed reference through $get: the click posts the
// form's state, the unsaved typing included, to the page's call route with the CSRF header (a blank reference's
// call answering 404 is the feature test's).
it('runs Check reference\'s closure with the reference typed, read through $get from the posted state', function (string $mode) {
    $page = withoutMotion(visit('/oriel-call-route')->{$mode}())->assertSee('Check reference');
    $page->script(<<<'JS'
        (() => {
            window.__referencePosts = [];
            const open = XMLHttpRequest.prototype.open;
            const header = XMLHttpRequest.prototype.setRequestHeader;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) { this.__ref = { method: String(method).toUpperCase(), path: new URL(String(url), location.href).pathname, xsrf: false }; return open.apply(this, arguments); };
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) { if (this.__ref && String(name).toLowerCase() === 'x-xsrf-token' && value !== '') this.__ref.xsrf = true; return header.apply(this, arguments); };
            XMLHttpRequest.prototype.send = function (body) { if (this.__ref && this.__ref.method === 'POST') { let data = null; try { data = JSON.parse(body); } catch (e) {} window.__referencePosts.push({ ...this.__ref, body: data }); } return send.apply(this, arguments); };
        })()
    JS);

    $page->fill('[data-slot="field"]:has(label:text-is("Reference")) input', 'ORI-99')->click('button:has-text("Check reference")')->assertSee('Reference ORI-99 is free');

    $calls = array_values(array_filter((array) $page->script('window.__referencePosts'), static fn (array $post): bool => $post['path'] === '/oriel-call-route/_oriel/call/check-reference'));

    expect($calls)->toHaveCount(1)
        ->and($calls[0]['xsrf'])->toBeTrue()
        ->and($calls[0]['body']['_oriel_reactive']['state']['reference'])->toBe('ORI-99');
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

// A modal whose second field is autofocus(): that field, not the first, holds the focus once the modal has opened, as
// v5's x-trap focuses `[autofocus]` (the dialog's own default is its first field).
it('focuses Name report\'s Owner field, which asks for it, when its modal opens', function (string $mode) {
    $page = withoutMotion(visit('/oriel-call-route')->{$mode}())->assertSee('Name report');

    $page->click('button:has-text("Name report")');
    awaitDialogOpen($page);
    eventually(fn () => expect($page->script('(() => { const field = document.activeElement?.closest(\'[data-slot="field"]\'); return document.activeElement?.tagName === "INPUT" && document.querySelector(\'[role="dialog"]\').contains(document.activeElement) ? field?.querySelector("label")?.textContent.trim() : null; })()'))->toStartWith('Owner'));
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

// A row action whose schema is a closure of the row's record: the modal mounts on the reactive route for that row's key
// and draws that row's name and status.
it('draws Details\' modal with the clicked row\'s own values', function (string $mode) {
    Project::factory()->create(['name' => 'Apollo', 'status' => 'active']);
    $borealis = Project::factory()->create(['name' => 'Borealis', 'status' => 'paused']);
    $page = withoutMotion(visit('/oriel-call-route')->{$mode}())->assertSee('Borealis');
    $page->script(CALL_ROUTE_POSTS);

    $page->click('[data-slot="table-body"] tr:has-text("Borealis") button:has-text("Details")');
    awaitDialogOpen($page);
    eventually(fn () => expect($page->script('[...document.querySelectorAll(\'[role="dialog"] input\')].map((input) => input.value)'))->toBe(['Borealis', 'paused']));

    $mounts = array_values(array_filter((array) $page->script('window.__callPosts'), static fn (array $post): bool => $post['path'] === '/oriel-call-route/_oriel/reactive'));

    expect($mounts)->not->toBeEmpty()
        ->and($mounts[0]['body']['_oriel_reactive']['action'] ?? null)->toBe('details')
        ->and((string) ($mounts[0]['body']['_oriel_reactive'][Page::REACTIVE_RECORD_KEY] ?? ''))->toBe((string) $borealis->id);
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

// The modal stack outlives the page in the persistent shell, so leaving the page must empty it: Back
// to the page before, and a link inside the modal to another page, each land with no dialog drawn.
it('closes an open modal when the reader goes Back to the page before, and when a link in it leads to another page', function () {
    $page = withoutMotion(visit('/oriel-check'));
    $page->click('[aria-label="Main"] >> text=Call route')->assertSee('Read guide');

    $page->click('button:has-text("Read guide")');
    awaitDialogOpen($page)->assertSeeIn('[role="dialog"]', 'The check page lists what each surface proves.');

    $page->back();
    eventually(fn () => expect($page->script('location.pathname'))->toBe('/oriel-check'));
    awaitDialogClosed($page)->assertNoAccessibilityIssues();

    $page->forward();
    eventually(fn () => expect($page->script('location.pathname'))->toBe('/oriel-call-route'));
    $page->assertSee('Read guide')->click('button:has-text("Read guide")');
    awaitDialogOpen($page)->click('[role="dialog"] >> text=Open the check page');
    eventually(fn () => expect($page->script('location.pathname'))->toBe('/oriel-check'));
    awaitDialogClosed($page)->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

// Row actions are drawn by their place in the row, so a bulk action that swaps Star for Unstar hands
// Star's button to Unstar. The click must post the action the button now draws.
it('runs the row action a button draws after a bulk action swapped the action at its place', function () {
    $apollo = Project::factory()->create(['name' => 'Apollo', 'status' => 'active']);
    $row = '[data-slot="table-body"] tr:has-text("Apollo")';
    $page = withoutMotion(visit('/oriel-call-route'))->assertSeeIn($row, 'Star');
    $page->script(CALL_ROUTE_POSTS);

    $page->click("{$row} [data-slot=\"table-select-row\"]")
        ->click('[data-slot="table-bulk-actions"]')
        ->click('[role="menuitem"]:has-text("Star selected")');
    eventually(fn () => expect($apollo->fresh()->status)->toBe('starred'));
    $page->assertSeeIn($row, 'Unstar');

    $page->click("{$row} button:has-text(\"Unstar\")");
    eventually(fn () => expect($apollo->fresh()->status)->toBe('active'));

    expect(array_column((array) $page->script('window.__callPosts'), 'path'))
        ->toContain("/oriel-call-route/_oriel/call/unstar/{$apollo->id}")
        ->not->toContain("/oriel-call-route/_oriel/call/star/{$apollo->id}");
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

// One action factory on two fields: the call names the field whose own Clear was clicked (D6), so the
// closure clears that field and leaves the other alone.
it('clears the field whose own Clear was clicked when two fields carry one Clear action', function () {
    $page = withoutMotion(visit('/oriel-call-route'))->assertSee('Names');
    $page->script(CALL_ROUTE_POSTS);

    $page->click('[data-slot="field"]:has(label:text-is("Nickname")) [data-slot="affix-suffix-actions"] button');
    eventually(fn () => expect($page->script(callRouteValue('Nickname')))->toBe(''));
    expect($page->script(callRouteValue('Alias')))->toBe('Ori');

    $posts = (array) $page->script('window.__callPosts');

    expect(array_column($posts, 'path'))->toBe(['/oriel-call-route/_oriel/reactive'])
        ->and($posts[0]['body'][Page::REACTIVE_KEY][Page::REACTIVE_CALL_KEY])->toBe(['action' => 'clear', 'field' => 'nickname']);
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

// v5 refuses an action refused under authorizationNotification() at mount, with the refusal as a toast:
// a ?tableAction= link and a state writing button each toast on the answer itself and change nothing.
it('draws the page with the refusal as a toast and no dialog for a ?tableAction= link to a refused row action', function () {
    $project = Project::factory()->create(['name' => 'Apollo']);
    $page = withoutMotion(visit("/oriel-call-route?tableAction=audit&tableActionRecord={$project->id}"));

    $page->assertSeeIn('[data-sonner-toast][data-type="error"]', 'Only an auditor may audit')
        ->assertMissing('[role="alertdialog"]');
    // The toast entered with the page, before withoutMotion() could stop its transition: scan it settled.
    eventually(fn () => expect($page->script('document.getAnimations().length'))->toBe(0));
    $page->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('toasts the refusal of a state writing action refused under authorizationNotification() and leaves the form state as it was', function () {
    $page = withoutMotion(visit('/oriel-call-route'))->assertSee('Overwrite note');

    $page->fill('[data-slot="field"]:has(label:text-is("Note")) input', 'mine')
        ->click('button:has-text("Overwrite note")')
        ->assertSeeIn('[data-sonner-toast][data-type="error"]', 'Only an editor may overwrite the note');
    expect($page->script(callRouteValue('Note')))->toBe('mine');
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

// v5 draws every visible toolbar action, a group of plain actions too: its trigger opens a menu whose
// member runs.
it('draws a toolbar group of plain actions, opens it and runs its member', function () {
    Project::factory()->create(['name' => 'Apollo']);
    $page = withoutMotion(visit('/oriel-call-route'))->assertSee('Apollo');

    $page->assertNoAccessibilityIssues()
        ->click('[data-slot="table-toolbar-actions"] button:has-text("Reports")')
        ->assertVisible('[role="menuitem"]:has-text("Summarise")')
        ->assertNoAccessibilityIssues();

    $page->click('[role="menuitem"]:has-text("Summarise")')
        ->assertSeeIn('[data-sonner-toast][data-type="success"]', 'Summary sent')
        ->assertNoJavaScriptErrors();
});

// The bell's poll is a background read: it keeps the errors a submit drew, and says so in its header.
it('keeps the form\'s errors on screen across the notification bell\'s poll, which it sends as a background read', function () {
    User::factory()->create(['email' => 'reader@example.com']);
    $page = withoutMotion(visit('/oriel-call-route?as=reader@example.com'))->assertSee('Reference');
    $page->script(<<<'JS'
        (() => {
            window.__bellReads = [];
            const open = XMLHttpRequest.prototype.open;
            const header = XMLHttpRequest.prototype.setRequestHeader;
            XMLHttpRequest.prototype.open = function (method, url) { const read = { method: String(method).toUpperCase(), partial: null, background: null, done: false }; this.__bell = read; this.addEventListener('loadend', () => { read.done = true; }); return open.apply(this, arguments); };
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                const lower = String(name).toLowerCase();
                if (this.__bell && lower === 'x-inertia-partial-data') { this.__bell.partial = String(value); if (value === 'orielDatabaseNotifications') window.__bellReads.push(this.__bell); }
                if (this.__bell && lower === 'x-oriel-background') this.__bell.background = String(value);
                return header.apply(this, arguments);
            };
        })()
    JS);

    $page->fill('[data-slot="field"]:has(label:text-is("Reference")) input', '')
        ->click('form:has(label:text-is("Reference")) button[type="submit"]')
        ->assertSee('The reference field is required.');

    // The bell polls every 30 seconds, a timer, so the wait is that interval and a margin.
    eventually(fn () => expect($page->script('window.__bellReads.some((read) => read.done)'))->toBeTrue(), 40_000);

    expect(((array) $page->script('window.__bellReads'))[0]['background'])->toBe('1');
    $page->assertSee('The reference field is required.')->assertNoJavaScriptErrors();
});

/** Whether a toast holding $text is on screen. */
function callRouteToast(string $text): string
{
    return sprintf('[...document.querySelectorAll("[data-sonner-toast]")].some((toast) => toast.textContent.includes(%s))', json_encode($text));
}

/** @return list<array<string, mixed>> the mount passes the page posted, as their reactive payloads */
function callRouteMountPasses(mixed $page): array
{
    return array_values(array_filter(array_map(
        static fn (array $post): array => ['path' => $post['path']] + (array) ($post['body'][Page::REACTIVE_KEY] ?? []),
        (array) $page->script('window.__callPosts'),
    ), static fn (array $post): bool => ($post[Page::REACTIVE_MOUNTING_KEY] ?? false) === true));
}

// v5 refuses a modal at mount under authorizationNotification() (InteractsWithActions.php:179-185): the
// click asks, the answer toasts, and nothing of the modal reached the page (core ADR-0170 amendment of
// 2026-12-02).
it('toasts a guest\'s refused header confirmation, form modal and grouped member on the click\'s mount pass, opening nothing and carrying none of the modal', function (string $mode) {
    $page = withoutMotion(visit('/oriel-call-route')->{$mode}())->assertSee('Purge drafts');
    $page->script(CALL_ROUTE_POSTS);

    // Neither the confirmation's description nor the form's fill reached the page, its props included.
    expect($page->script('document.documentElement.outerHTML.includes("B-7")'))->toBeFalse();

    $page->click('button:has-text("Purge drafts")');
    eventually(fn () => expect($page->script(callRouteToast('Only a member may purge drafts')))->toBeTrue());
    $page->assertMissing('[role="alertdialog"]')->assertMissing('[role="dialog"]');

    $page->click('button:has-text("Rename board")');
    eventually(fn () => expect($page->script(callRouteToast('Only a member may rename the board')))->toBeTrue());
    $page->assertMissing('[role="alertdialog"]')->assertMissing('[role="dialog"]');

    $page->click('button:has-text("Board tools")')->click('[role="menuitem"]:has-text("Wipe board")');
    eventually(fn () => expect($page->script(callRouteToast('Only a member may wipe the board')))->toBeTrue());
    $page->assertMissing('[role="alertdialog"]')->assertMissing('[role="dialog"]');

    expect(array_map(static fn (array $pass): array => [$pass['path'], $pass['action']], callRouteMountPasses($page)))->toBe([
        ['/oriel-call-route/_oriel/reactive', 'purge-drafts'],
        ['/oriel-call-route/_oriel/reactive', 'rename-board'],
        ['/oriel-call-route/_oriel/reactive', 'wipe-board'],
    ])
        ->and($page->script('document.documentElement.outerHTML.includes("B-7")'))->toBeFalse();
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

it('opens the same confirmation and form modal at once, filled, for a reader they allow, with no mount pass', function () {
    User::factory()->create(['email' => 'reader@example.com']);
    $page = withoutMotion(visit('/oriel-call-route?as=reader@example.com'))->assertSee('Purge drafts');
    $page->script(CALL_ROUTE_POSTS);

    awaitDialogOpen($page->click('button:has-text("Purge drafts")'));
    $page->assertSeeIn('[role="alertdialog"]', 'Purges the drafts of board B-7')
        ->click('[role="alertdialog"] button:has-text("Confirm")');
    eventually(fn () => expect($page->script(callRouteToast('Drafts purged')))->toBeTrue());
    awaitDialogClosed($page);

    awaitDialogOpen($page->click('button:has-text("Rename board")'));
    $page->assertValue('[role="dialog"] input', 'Board B-7')->assertNoAccessibilityIssues();

    expect(callRouteMountPasses($page))->toBe([]);
});

it('toasts a row action refused for its row on that row\'s mount pass, opening nothing, while another row opens at once', function () {
    $locked = Project::factory()->create(['name' => 'Locked']);
    $open = Project::factory()->create(['name' => 'Open']);
    $page = withoutMotion(visit('/oriel-call-route'))->assertSee('Locked');
    $page->script(CALL_ROUTE_POSTS);

    $page->click('[data-slot="table-body"] tr:has-text("Locked") button:has-text("Refund")');
    eventually(fn () => expect($page->script(callRouteToast('A locked project cannot be refunded')))->toBeTrue());
    $page->assertMissing('[role="alertdialog"]');

    // Audit asks no row, so every row's click is refused the same way, on its own row's mount pass.
    $page->click('[data-slot="table-body"] tr:has-text("Open") button:has-text("Audit")');
    eventually(fn () => expect($page->script(callRouteToast('Only an auditor may audit')))->toBeTrue());
    $page->assertMissing('[role="alertdialog"]');

    $passes = callRouteMountPasses($page);

    expect(array_map(static fn (array $pass): array => [$pass['path'], $pass['action'], $pass[Page::REACTIVE_RECORD_KEY] ?? null], $passes))->toBe([
        ['/oriel-call-route/_oriel/reactive', 'refund', (string) $locked->id],
        ['/oriel-call-route/_oriel/reactive', 'audit', (string) $open->id],
    ]);

    // The positive control: the open row's Refund opens its confirmation with no mount pass, and runs.
    awaitDialogOpen($page->click('[data-slot="table-body"] tr:has-text("Open") button:has-text("Refund")'));
    $page->assertSeeIn('[role="alertdialog"]', 'Refunds the budget of Open')->assertNoAccessibilityIssues()
        ->click('[role="alertdialog"] button:has-text("Confirm")');
    eventually(fn () => expect($page->script(callRouteToast('Refunded Open')))->toBeTrue());
    expect(callRouteMountPasses($page))->toHaveCount(2);
});

// v5 hands a group's members the field the group sits on (schemas Components/Concerns/HasActions.php
// prepareActionGroup()), so one factory on two fields writes the field whose group was used.
it('writes only the field whose dropdown group or button group member was clicked when two fields carry one action', function () {
    $page = withoutMotion(visit('/oriel-call-route'))->assertSee('Names');
    $page->script(CALL_ROUTE_POSTS);

    $page->click('button:has-text("Nickname tools")')->click('[role="menuitem"]:has-text("Shout")');
    eventually(fn () => expect($page->script(callRouteValue('Nickname')))->toBe('ELLE'));
    expect($page->script(callRouteValue('Alias')))->toBe('Ori');

    $page->click('[data-slot="field"]:has(label:text-is("Alias")) button:has-text("Initial")');
    eventually(fn () => expect($page->script(callRouteValue('Alias')))->toBe('O'));
    expect($page->script(callRouteValue('Nickname')))->toBe('ELLE');

    $calls = array_map(static fn (array $post): mixed => $post['body'][Page::REACTIVE_KEY][Page::REACTIVE_CALL_KEY] ?? null, (array) $page->script('window.__callPosts'));

    expect($calls)->toBe([['action' => 'shout', 'field' => 'nickname'], ['action' => 'initial', 'field' => 'alias']]);
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('draws each refusal toast of two ?tableAction= links in a row once', function () {
    $project = Project::factory()->create(['name' => 'Apollo']);
    $url = "/oriel-call-route?tableAction=audit&tableActionRecord={$project->id}";
    $count = '[...document.querySelectorAll("[data-sonner-toast]")].filter((toast) => toast.textContent.includes("Only an auditor may audit")).length';
    $page = withoutMotion(visit($url));
    eventually(fn () => expect($page->script($count))->toBe(1));

    $page->navigate($url);
    eventually(fn () => expect($page->script($count))->toBeGreaterThan(0));
    // The page drew the second visit's answer whole: its toasts are all there.
    $page->assertSee('Guarded actions');
    expect($page->script($count))->toBe(1);
});

// R3-03: the bulk menu's confirmation draws DeleteBulkAction's trash icon in the danger colour, as a lone
// bulk action's does.
it('draws the bulk delete confirmation opened from the bulk menu with its trash icon in the danger colour', function (string $mode) {
    Project::factory()->create(['name' => 'Gone']);
    $page = withoutMotion(visit('/oriel-call-route')->{$mode}())->assertSee('Gone');

    $page->click('[data-slot="table-select-page"]')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('[role="menuitem"]:has-text("Delete selected")');
    awaitDialogOpen($page);

    $icon = (array) $page->script(<<<'JS'
        (() => {
            const icon = document.querySelector('[role="alertdialog"] [data-slot="modal-icon"]');
            const probe = Object.assign(document.createElement('span'), { className: 'text-destructive' });
            document.body.append(probe);
            const danger = getComputedStyle(probe).color;
            probe.remove();
            return { trash: icon?.querySelector('svg')?.classList.contains('lucide-trash-2') ?? false, color: icon ? getComputedStyle(icon.querySelector('svg')).color : null, danger };
        })()
    JS);

    expect($icon['trash'])->toBeTrue()
        ->and($icon['color'])->toBe($icon['danger']);
    $page->assertNoAccessibilityIssues();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

// The icons the server names that neither the renderer's curated map nor the app once registered drew no glyph.
it('draws a glyph for the Lock and Pin row actions\' icons', function () {
    Project::factory()->create(['name' => 'Borealis']);

    $page = withoutMotion(visit('/oriel-call-route'))->assertSee('Borealis');

    $glyphs = $page->script(<<<'JS'
        ['Lock', 'Pin'].map((label) => {
            const button = [...document.querySelectorAll('[data-slot="table-body"] tr:first-child [data-slot="table-cell-action"] button, [data-slot="table-body"] tr:first-child button')].find((element) => element.textContent.trim() === label);
            const svg = button?.querySelector('svg');
            const box = svg?.getBoundingClientRect();

            return { label, drawn: svg !== null && svg !== undefined && svg.children.length > 0 && box.width > 0 };
        })
    JS);

    expect($glyphs)->toBe([['label' => 'Lock', 'drawn' => true], ['label' => 'Pin', 'drawn' => true]]);
});
