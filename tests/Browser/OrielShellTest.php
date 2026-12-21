<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;
use App\Support\DemoNotifiable;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Action;

/**
 * OrielShell, the default application shell (ADR-0154), as the Oriel pages' persistent layout:
 * the sidebar shortcut yielding to fields (D8), the search chord (S1), the rail and the phone
 * sheet, geometry, badges, breadcrumbs, the lazy navigation prop on the wire, and axe in every
 * state.
 */
const SHELL_SIDEBAR = '[data-slot="sidebar"]:not([data-mobile])';
const SHELL_SHEET = '[data-slot="sidebar"][data-mobile="true"]';
const SHELL_TRIGGER = '[data-slot="sidebar-trigger"]';
const SHELL_SEARCH = '[data-slot="global-search-input"]';
const SHELL_ITEM = '[data-slot="shell-item"]';
const SHELL_BODY = 'html > body';

/** The sidebar's state after the frame that follows the keydown, so Vue's patch has landed. */
function shellStateAfterFrame(): string
{
    return 'new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(() => resolve(document.querySelector(\''.SHELL_SIDEBAR.'\').dataset.state))))';
}

/**
 * Counts the sidebar chord at the window in the bubble phase, where the vendored provider listens.
 * Idempotent, since script() may run twice.
 */
function shellCountChordAtWindow(): string
{
    return <<<'JS'
        (() => {
            window.__shellChords = 0;
            if (!window.__shellChordProbe) {
                window.__shellChordProbe = true;
                window.addEventListener('keydown', (e) => {
                    if (e.key === 'b' && (e.metaKey || e.ctrlKey)) window.__shellChords++;
                });
            }
        })()
    JS;
}

/**
 * Records every Inertia XHR: url, method, the partial header and the props keys of the response.
 * Idempotent, since script() may run twice.
 */
function shellRecordRequests(): string
{
    return <<<'JS'
        (() => {
            window.__shellRequests = [];
            if (window.__shellRecorder) return;
            window.__shellRecorder = true;
            const open = XMLHttpRequest.prototype.open;
            const header = XMLHttpRequest.prototype.setRequestHeader;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) {
                this.__shell = { method: String(method).toUpperCase(), url: String(url), partial: null, keys: null };
                return open.apply(this, arguments);
            };
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                if (this.__shell && String(name).toLowerCase() === 'x-inertia-partial-data') this.__shell.partial = String(value);
                return header.apply(this, arguments);
            };
            XMLHttpRequest.prototype.send = function () {
                const entry = this.__shell;
                if (entry) {
                    this.addEventListener('loadend', () => {
                        try { entry.keys = Object.keys(JSON.parse(this.responseText).props ?? {}); } catch (e) { entry.keys = []; }
                        window.__shellRequests.push(entry);
                    });
                }
                return send.apply(this, arguments);
            };
        })()
    JS;
}

/** @return array{x: float, y: float, width: float, height: float, right: float, bottom: float}|null */
function shellBox($page, string $selector): ?array
{
    return $page->script('(() => { const e = document.querySelector('.json_encode($selector).'); if (!e) return null; const b = e.getBoundingClientRect(); return { x: b.x, y: b.y, width: b.width, height: b.height, right: b.right, bottom: b.bottom }; })()');
}

/**
 * The left edges of the iconless Check item's label and of a neighbour's label that has an icon,
 * in the same menu, inside $scope.
 *
 * @return array{check: float, neighbour: float}
 */
function shellLabelEdges($page, string $scope): array
{
    return $page->script('(() => {
        const label = (a) => [...a.children].find((e) => e.tagName === "SPAN" && !e.dataset.slot).getBoundingClientRect().x;
        const check = document.querySelector('.json_encode($scope.' a[data-slot="shell-item"][href="/oriel-check"]').');
        const neighbour = [...check.closest("[data-sidebar=menu]").querySelectorAll("a[data-slot=shell-item]")].find((a) => a.querySelector(":scope > svg"));
        return { check: label(check), neighbour: label(neighbour) };
    })()');
}

function shellCollapse($page)
{
    $page->click(SHELL_TRIGGER)->assertAttribute(SHELL_SIDEBAR, 'data-state', 'collapsed');

    return $page;
}

function seedShellNotifications(): void
{
    $demo = User::factory()->create(['email' => DemoNotifiable::EMAIL, 'name' => 'Ada Lovelace']);

    Notification::make()->title('Nightly backup finished')->success()->sendToDatabase($demo);
    Notification::make()->title('Adapter drift detected')->warning()->sendToDatabase($demo);
    Notification::make()->title('Deployment failed')->danger()->sendToDatabase($demo);
}

describe('the sidebar shortcut (D8)', function () {
    it('collapses the sidebar from the page body, the positive control', function () {
        $page = withoutMotion(visit('/oriel-check')->inLightMode());
        $page->script(shellCountChordAtWindow());

        $page->keys(SHELL_BODY, 'ControlOrMeta+b');

        expect($page->script('window.__shellChords'))->toBe(1);
        $page->assertScript(shellStateAfterFrame(), 'collapsed');
    });

    it('keeps the chord for the rich editor: bold applied, the sidebar still expanded', function () {
        $project = Project::factory()->create(['name' => 'Chord demo', 'body' => '<p>plain words</p>']);
        $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());
        $page->assertPresent('.oriel-rich-editor .ProseMirror');
        $page->script(shellCountChordAtWindow());

        $page->click('.oriel-rich-editor .ProseMirror p')
            ->keys('.oriel-rich-editor .ProseMirror', 'ControlOrMeta+a')
            ->keys('.oriel-rich-editor .ProseMirror', 'ControlOrMeta+b');

        eventually(fn () => expect($page->script('document.querySelector(".oriel-rich-editor .ProseMirror").innerHTML'))->toContain('<strong>'));
        $page->assertScript(shellStateAfterFrame(), 'expanded');
        expect($page->script('window.__shellChords'))->toBe(0);
    });

    it('keeps the chord for the markdown editor: the bold marker inserted, the sidebar still expanded', function () {
        $project = Project::factory()->create(['name' => 'Chord demo', 'description' => 'words']);
        $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());
        $page->assertPresent('.oriel-markdown .CodeMirror');
        $page->script(shellCountChordAtWindow());

        $page->click('.oriel-markdown .CodeMirror')
            ->keys('.oriel-markdown .CodeMirror textarea', 'ControlOrMeta+a')
            ->keys('.oriel-markdown .CodeMirror textarea', 'ControlOrMeta+b');

        eventually(fn () => expect($page->script('document.querySelector(".oriel-markdown .CodeMirror").CodeMirror.getValue()'))->toBe('**words**'));
        $page->assertScript(shellStateAfterFrame(), 'expanded');
        expect($page->script('window.__shellChords'))->toBe(0);
    });

    it('keeps the chord for a plain contenteditable: bold applied, the sidebar still expanded', function () {
        $page = withoutMotion(visit('/oriel-check')->inLightMode());
        $page->script(shellCountChordAtWindow());
        $page->script(<<<'JS'
            (() => {
                const box = document.createElement('div');
                box.contentEditable = 'true';
                box.id = 'shell-editable';
                box.setAttribute('aria-label', 'Editable');
                box.textContent = 'plain words';
                document.querySelector('[data-slot="shell-content"]').prepend(box);
            })()
        JS);

        $page->click('#shell-editable')
            ->keys('#shell-editable', 'ControlOrMeta+a')
            ->keys('#shell-editable', 'ControlOrMeta+b');

        eventually(fn () => expect($page->script('document.querySelector("#shell-editable").innerHTML'))->toContain('<b>'));
        $page->assertScript(shellStateAfterFrame(), 'expanded');
        expect($page->script('window.__shellChords'))->toBe(0);
    });

    it('keeps the chord for a text input and a textarea: the field keeps focus and value, the sidebar still expanded', function (string $field) {
        $page = withoutMotion(visit('/oriel-form')->inLightMode());
        $page->script(shellCountChordAtWindow());

        $page->fill($field, 'Ada')->keys($field, 'ControlOrMeta+b');

        $page->assertScript(shellStateAfterFrame(), 'expanded');
        expect($page->script('window.__shellChords'))->toBe(0)
            ->and($page->script('document.activeElement.placeholder'))->toBe(str_replace(['[placeholder="', '"]'], '', $field))
            ->and($page->script('document.activeElement.value'))->toBe('Ada');
    })->with(['[placeholder="Ada Lovelace"]', '[placeholder="How can we help?"]']);
});

describe('the search chord (S1)', function () {
    it('focuses the sidebar search from the page body and from a plain input', function () {
        $page = withoutMotion(visit('/oriel-form')->inLightMode());

        $page->keys(SHELL_BODY, 'ControlOrMeta+k');
        $page->assertScript('document.activeElement?.dataset.slot', 'global-search-input');

        $page->click('[placeholder="Ada Lovelace"]')->keys('[placeholder="Ada Lovelace"]', 'ControlOrMeta+k');
        $page->assertScript('document.activeElement?.dataset.slot', 'global-search-input');
    });

    it('leaves the chord to the markdown editor link command, and search stays shut', function () {
        $project = Project::factory()->create(['name' => 'Chord demo', 'description' => 'words']);
        $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit")->inLightMode());
        $page->assertPresent('.oriel-markdown .CodeMirror');

        $page->click('.oriel-markdown .CodeMirror')
            ->keys('.oriel-markdown .CodeMirror textarea', 'ControlOrMeta+a')
            ->keys('.oriel-markdown .CodeMirror textarea', 'ControlOrMeta+k');

        // The link command's own edit is the settled signal before the negative reads.
        eventually(fn () => expect($page->script('document.querySelector(".oriel-markdown .CodeMirror").CodeMirror.getValue()'))->toContain('[words]('));
        expect($page->script('document.activeElement?.dataset.slot ?? null'))->not->toBe('global-search-input')
            ->and($page->script('document.activeElement.closest(".CodeMirror") !== null'))->toBeTrue();
        $page->assertMissing('[data-slot="global-search-results"]');
    });

    it('expands the rail and focuses the field on the chord', function () {
        $page = shellCollapse(withoutMotion(visit('/oriel-check')->inLightMode()));
        $page->assertMissing(SHELL_SEARCH);

        $page->keys(SHELL_BODY, 'ControlOrMeta+k');

        $page->assertAttribute(SHELL_SIDEBAR, 'data-state', 'expanded')
            ->assertScript('document.activeElement?.dataset.slot', 'global-search-input');
    });

    it('expands the rail and focuses the field from the rail search button', function () {
        $page = shellCollapse(withoutMotion(visit('/oriel-check')->inLightMode()));

        $page->click('[data-slot="shell-rail-search"]');

        $page->assertAttribute(SHELL_SIDEBAR, 'data-state', 'expanded')
            ->assertScript('document.activeElement?.dataset.slot', 'global-search-input');
    });
});

describe('desktop geometry at 1440 by 900', function () {
    it('lays out the expanded sidebar and the inset panel as the ADR states', function () {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check')->inLightMode()), 1440, 900);

        $gap = shellBox($page, '[data-slot="sidebar-gap"]');
        $inset = shellBox($page, '[data-slot="sidebar-inset"]');
        $style = $page->script('(() => { const s = getComputedStyle(document.querySelector(\'[data-slot="sidebar-inset"]\')); return [s.borderTopLeftRadius, s.borderTopWidth, s.borderLeftWidth, s.marginTop, s.marginRight]; })()');

        expect($gap['width'])->toBe(256)
            ->and($inset['x'])->toBe(256)
            ->and($inset['y'])->toBe(8)
            ->and(1440 - $inset['right'])->toBe(8)
            ->and($style)->toBe(['12px', '1px', '1px', '8px', '8px'])
            ->and(shellBox($page, '[data-slot="shell-header"]')['height'])->toBe(56)
            ->and(shellBox($page, SHELL_ITEM)['height'])->toBe(32)
            ->and(shellBox($page, '[data-slot="shell-brand"]')['height'])->toBe(48)
            ->and(shellBox($page, SHELL_SEARCH)['height'])->toBe(36)
            ->and(shellBox($page, SHELL_TRIGGER)['height'])->toBe(32);

        // Region 1: the inset variant paints the window the sidebar colour. The renderer's own literals
        // reaching this host's Tailwind are proven by the 1px border above and the tinted badge below.
        expect($page->script('getComputedStyle(document.querySelector(\'[data-slot="sidebar-wrapper"]\')).backgroundColor'))
            ->toBe($page->script('(() => { const p = document.createElement("i"); p.style.color = "var(--sidebar)"; document.body.append(p); const c = getComputedStyle(p).color; p.remove(); return c; })()'));
    });

    it('keeps a wide table inside the panel, so the page never scrolls sideways', function () {
        Project::factory()->count(3)->create();
        $page = resizeAndSettle(withoutMotion(visit('/oriel-projects')->inLightMode()), 1440, 900);
        $page->assertPresent('[data-slot="table-body"]');

        $table = $page->script('(() => { const t = document.querySelector(\'[data-slot="table"]\'); return [t.scrollWidth, t.clientWidth]; })()');

        // The table's content is wider than the panel's 1128px column (1440 less the sidebar, the
        // right inset and the content padding), the case that used to stretch the panel.
        expect($table[0])->toBeGreaterThan(1440 - 256 - 8 - 48)
            ->and(1440 - shellBox($page, '[data-slot="sidebar-inset"]')['right'])->toBe(8)
            ->and($page->script('document.documentElement.scrollWidth'))->toBe(1440);
    });

    it('collapses to the icon rail: 64px of layout, a 66px container and the panel at 72px', function () {
        $page = shellCollapse(resizeAndSettle(withoutMotion(visit('/oriel-check')->inLightMode()), 1440, 900));
        $page->assertScript(shellStateAfterFrame(), 'collapsed');

        $item = shellBox($page, SHELL_ITEM);

        $user = shellBox($page, '[data-testid="user-login"]');

        expect(shellBox($page, '[data-slot="sidebar-gap"]')['width'])->toBe(64)
            ->and(shellBox($page, '[data-slot="sidebar-container"]')['width'])->toBe(66)
            ->and(shellBox($page, '[data-slot="sidebar-inset"]')['x'])->toBe(72)
            ->and([$item['width'], $item['height']])->toBe([32, 32])
            // The playground's user row is a 32px tile on the items' column, as the brand tile is.
            ->and([$user['x'], $user['width'], $user['height']])->toBe([$item['x'], 32, 32]);
    });
});

describe('the icon rail', function () {
    it('names each item by a tooltip and keeps its name, hides group labels and badges, and draws a letter for an item with no icon', function () {
        User::factory()->count(2)->create();
        $page = withoutMotion(visit('/oriel-check')->inLightMode());

        // Expanded: the letter keeps its box but is not painted, the badge is.
        $page->assertScript('getComputedStyle(document.querySelector(\'a[data-slot="shell-item"][href="/oriel-check"] [data-slot="shell-item-letter"]\')).visibility', 'hidden')
            ->assertVisible('a[data-slot="shell-item"][href="/oriel-users"] + [data-slot="shell-item-badge"]');

        shellCollapse($page);

        $page->assertSeeIn('a[data-slot="shell-item"][href="/oriel-check"] [data-slot="shell-item-letter"]', 'C')
            ->assertVisible('a[data-slot="shell-item"][href="/oriel-check"] [data-slot="shell-item-letter"]')
            ->assertScript('getComputedStyle(document.querySelector(\'a[data-slot="shell-item"][href="/oriel-check"] [data-slot="shell-item-letter"]\')).visibility', 'visible')
            ->assertScript('getComputedStyle(document.querySelector(\'a[data-slot="shell-item"][href="/oriel-users"] + [data-slot="shell-item-badge"]\')).display', 'none')
            ->assertScript('getComputedStyle(document.querySelector(\'[data-slot="sidebar-group-label"]\')).opacity', '0')
            ->assertAttribute('a[data-slot="shell-item"][href="/oriel-users"]', 'aria-label', 'Users, 2');

        $page->hover('a[data-slot="shell-item"][href="/oriel-tasks"]')
            ->assertSeeIn('[data-slot="tooltip-content"]', 'Tasks');
    });
});

describe('an item with no icon', function () {
    it('reserves the icon box, so its label starts at its neighbours\' edge in the expanded sidebar and the phone sheet', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check')->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}()), 1440, 900);

        $page->assertAttribute(SHELL_SIDEBAR, 'data-state', 'expanded')
            ->assertAttribute('a[data-slot="shell-item"][href="/oriel-check"] [data-slot="shell-item-letter"]', 'aria-hidden', 'true');
        $edges = shellLabelEdges($page, SHELL_SIDEBAR);
        expect($edges['check'])->toBe($edges['neighbour']);

        resizeAndSettle($page, 390, 844)->click(SHELL_TRIGGER);
        awaitDialogOpen($page);

        $edges = shellLabelEdges($page, SHELL_SHEET);
        expect($edges['check'])->toBe($edges['neighbour']);
        $page->assertNoAccessibilityIssues();
    })->with(['light', 'dark']);
});

describe('the sidebar_state cookie (R4)', function () {
    it('draws the rail at first paint when the cookie says collapsed, read on the server', function () {
        $page = withoutMotion(visit('/oriel-check')->inLightMode());
        $page->assertAttribute(SHELL_SIDEBAR, 'data-state', 'expanded');

        $page->script('document.cookie = "sidebar_state=false; path=/"');
        $page->refresh();

        $page->assertAttribute(SHELL_SIDEBAR, 'data-state', 'collapsed')
            ->assertScript("document.getElementById('app').__vue_app__.config.globalProperties.\$page.props.sidebarOpen", false);
        expect(shellBox($page, '[data-slot="sidebar-gap"]')['width'])->toBe(64);
    });
});

describe('the trigger and the skip link', function () {
    it('makes the skip link the first focusable element, and moves focus to main', function () {
        $page = withoutMotion(visit('/oriel-check')->inLightMode());

        $page->keys(SHELL_BODY, 'Tab')
            ->assertScript('document.activeElement?.dataset.slot', 'shell-skip-link')
            ->assertVisible('[data-slot="shell-skip-link"]')
            ->keys('[data-slot="shell-skip-link"]', 'Enter')
            ->assertScript('document.activeElement?.tagName', 'MAIN')
            ->assertScript('document.activeElement?.dataset.slot', 'sidebar-inset');
    });
});

describe('the phone sheet at 390 by 844', function () {
    it('puts no sidebar in the flow, fills the width with the panel and shows the page title', function () {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check')->inLightMode()), 390, 844);

        $inset = shellBox($page, '[data-slot="sidebar-inset"]');

        $page->assertMissing(SHELL_SIDEBAR)
            ->assertSeeIn('[data-slot="shell-title"]', 'Oriel Check');

        expect([$inset['x'], $inset['y'], $inset['width']])->toBe([0, 0, 390])
            ->and($page->script('getComputedStyle(document.querySelector(\'[data-slot="sidebar-inset"]\')).borderTopLeftRadius'))->toBe('0px')
            ->and(shellBox($page, SHELL_TRIGGER)['height'])->toBe(44)
            ->and($page->script('document.documentElement.scrollWidth'))->toBe($page->script('document.documentElement.clientWidth'));
    });

    it('opens a modal sheet three quarters of the viewport wide with 44px items and centred badges, traps focus, closes on Escape and returns focus to the trigger', function () {
        User::factory()->count(2)->create();
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check')->inLightMode()), 390, 844);

        $page->assertAttribute(SHELL_TRIGGER, 'aria-expanded', 'false')
            ->click(SHELL_TRIGGER);
        awaitDialogOpen($page);

        $page->assertAttribute(SHELL_TRIGGER, 'aria-expanded', 'true')
            ->assertAttribute(SHELL_SHEET, 'role', 'dialog')
            ->assertScript('document.querySelector(\''.SHELL_SHEET.'\').contains(document.activeElement)', true);

        // The vendored sheet's data-[side=left]:w-3/4 outranks the sidebar's w-(--sidebar-width), so it
        // draws three quarters of the viewport, not the 18rem ADR-0154 Q7 assumed: a maintainer question.
        $item = shellBox($page, SHELL_SHEET.' a[data-slot="shell-item"][href="/oriel-users"]');
        $badge = shellBox($page, SHELL_SHEET.' a[data-slot="shell-item"][href="/oriel-users"] + [data-slot="shell-item-badge"]');

        expect(shellBox($page, SHELL_SHEET)['width'])->toBe(390 * 3 / 4)
            ->and($item['height'])->toBe(44)
            ->and($badge['y'] + $badge['height'] / 2)->toEqual($item['y'] + $item['height'] / 2)
            ->and(shellBox($page, '[data-slot="shell-close"]')['height'])->toBe(44);

        // Tab from the last control wraps inside the sheet.
        $page->keys(SHELL_SHEET.' [data-testid="user-login"]', 'Tab')
            ->assertScript('document.querySelector(\''.SHELL_SHEET.'\').contains(document.activeElement)', true);

        $page->keys(SHELL_SHEET, 'Escape');
        awaitDialogClosed($page);

        $page->assertMissing(SHELL_SHEET)
            ->assertAttribute(SHELL_TRIGGER, 'aria-expanded', 'false')
            ->assertScript('document.activeElement?.dataset.slot', 'sidebar-trigger');
    });

    it('closes the sheet from its close button', function () {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check')->inLightMode()), 390, 844);

        $page->click(SHELL_TRIGGER);
        awaitDialogOpen($page);

        $page->assertAttribute('[data-slot="shell-close"]', 'aria-label', 'Close sidebar')
            ->click('[data-slot="shell-close"]');
        awaitDialogClosed($page);

        $page->assertMissing(SHELL_SHEET);
    });

    it('closes the sheet when a link is followed, with the visit asserted on the wire', function () {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check')->inLightMode()), 390, 844);
        $page->script(shellRecordRequests());

        $page->click(SHELL_TRIGGER);
        awaitDialogOpen($page);
        $page->click(SHELL_SHEET.' a[data-slot="shell-item"][href="/oriel-form"]');

        eventually(fn () => expect($page->script('window.__shellRequests.map((r) => [r.method, new URL(r.url, location.href).pathname, r.partial])'))
            ->toBe([['GET', '/oriel-form', null]]));
        $page->assertPathIs('/oriel-form');
        awaitDialogClosed($page);
        $page->assertMissing(SHELL_SHEET);
    });

    it('opens the sheet and focuses the field from the header search button', function () {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check')->inLightMode()), 390, 844);

        $page->assertAttribute('[data-slot="shell-phone-search"]', 'aria-label', 'Search')
            ->click('[data-slot="shell-phone-search"]');
        awaitDialogOpen($page);

        $page->assertScript('document.activeElement?.dataset.slot', 'global-search-input')
            ->assertScript('document.querySelector(\''.SHELL_SHEET.'\').contains(document.activeElement)', true);
    });
});

describe('navigation items', function () {
    it('names a badged item "{label}, {badge}", draws its colour and tooltip, and leaves an unbadged item its label', function () {
        seedShellNotifications();
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check')->inLightMode()), 1440, 900);
        $badge = 'a[data-slot="shell-item"][href="/oriel-notifications"] + [data-slot="shell-item-badge"]';

        $page->assertAttribute('a[data-slot="shell-item"][href="/oriel-notifications"]', 'aria-label', 'Notifications, 3')
            ->assertSeeIn($badge, '3')
            ->assertScript('document.querySelector(\''.$badge.'\').className.includes("bg-warning/10")', true)
            ->assertScript('document.querySelector(\'a[data-slot="shell-item"][href="/oriel-tasks"]\').hasAttribute("aria-label")', false)
            ->assertScript('document.querySelector(\'a[data-slot="shell-item"][href="/oriel-tasks"]\').textContent.trim()', 'Tasks')
            ->assertScript('document.getElementById(document.querySelector(\'a[data-slot="shell-item"][href="/oriel-notifications"]\').getAttribute("aria-describedby")).textContent.trim()', 'Unread notifications');

        // The hover area is the badge's own box, and the tooltip opens beside it.
        $area = shellBox($page, 'a[data-slot="shell-item"][href="/oriel-notifications"] [data-slot="shell-item-badge-tooltip"]');
        $drawn = shellBox($page, $badge);

        expect($area)->not->toBeNull()
            ->and($area['x'])->toBeLessThanOrEqual($drawn['x'])
            ->and($area['right'])->toBeGreaterThanOrEqual($drawn['right']);

        $page->hover('a[data-slot="shell-item"][href="/oriel-notifications"] [data-slot="shell-item-badge-tooltip"]')
            ->assertSeeIn('[data-slot="tooltip-content"]', 'Unread notifications');

        $tip = shellBox($page, '[data-slot="tooltip-content"]');

        expect($page->script('document.querySelector(\'[data-slot="tooltip-content"]\').dataset.side'))->toBe('top')
            ->and($tip['bottom'])->toBeLessThanOrEqual($drawn['y']);

        // A click on the badge area follows the item's link.
        $page->script(shellRecordRequests());
        $page->click('a[data-slot="shell-item"][href="/oriel-notifications"] [data-slot="shell-item-badge-tooltip"]');

        eventually(fn () => expect($page->script('window.__shellRequests.map((r) => [r.method, new URL(r.url, location.href).pathname])'))
            ->toBe([['GET', '/oriel-notifications']]));
        $page->assertPathIs('/oriel-notifications');
    });
});

describe('the navigation prop on the wire', function () {
    it('skips both shell props on a table sort, keeps the sidebar, and sends both on a visit', function () {
        Project::factory()->count(3)->create();
        $page = withoutMotion(visit('/oriel-projects')->inLightMode());
        $page->assertPresent('[data-slot="table-body"]');
        $items = $page->script('document.querySelectorAll(\'[data-slot="shell-item"]\').length');
        expect($items)->toBeGreaterThan(0);
        $page->script(shellRecordRequests());

        $page->click('[data-slot="table-head"] button:has-text("Name")');

        eventually(fn () => expect($page->script('window.__shellRequests.length'))->toBe(1));
        $sort = $page->script('window.__shellRequests[0]');

        expect($sort['partial'])->toBe('envelope')
            ->and($sort['keys'])->not->toContain('orielNavigation')
            ->and($sort['keys'])->not->toContain('orielBreadcrumbs');
        $page->assertCount(SHELL_ITEM, $items);

        $page->click('a[data-slot="shell-item"][href="/oriel-tasks"]');

        eventually(fn () => expect($page->script('window.__shellRequests.length'))->toBe(2));
        $visit = $page->script('window.__shellRequests[1]');

        expect($visit['partial'])->toBeNull()
            ->and($visit['keys'])->toContain('orielNavigation')
            ->and($visit['keys'])->toContain('orielBreadcrumbs');
        $page->assertAttribute('a[data-slot="shell-item"][href="/oriel-tasks"]', 'aria-current', 'page');
    });
});

describe('the theme button', function () {
    it('cycles light, dark and system on one keyboard operable button with a focus ring, and keeps the choice across a reload with no flash for system', function () {
        $page = withoutMotion(visit('/oriel-check')->inDarkMode());
        $button = '[data-slot="shell-theme-switcher"]';
        $ring = 'getComputedStyle(document.activeElement).boxShadow';

        // No stored choice: system, which the dark scheme draws dark.
        $page->assertCount($button, 1)
            ->assertAttribute($button, 'data-appearance', 'system')
            ->assertAttribute($button, 'aria-label', 'Theme: System, Enable light theme')
            ->assertScript('document.documentElement.classList.contains("dark")', true)
            ->assertNoAccessibilityIssues();

        $page->keys($button, ['Enter']);

        eventually(fn () => expect($page->script('document.activeElement.dataset.appearance'))->toBe('light'));
        $page->assertAttribute($button, 'aria-label', 'Theme: Light, Enable dark theme')
            ->assertSeeIn('[data-slot="shell-theme-status"]', 'Theme: Light')
            ->assertScript('localStorage.getItem("appearance")', 'light')
            ->assertScript('document.cookie.split("; ").includes("appearance=light")', true)
            ->assertScript('document.documentElement.classList.contains("dark")', false)
            ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'light')
            ->assertNoAccessibilityIssues();
        expect($page->script($ring))->not->toBe('none');

        $page->keys($button, [' ']);

        eventually(fn () => expect($page->script('document.activeElement.dataset.appearance'))->toBe('dark'));
        $page->assertAttribute($button, 'aria-label', 'Theme: Dark, Enable system theme')
            ->assertScript('localStorage.getItem("appearance")', 'dark')
            ->assertScript('document.documentElement.classList.contains("dark")', true)
            ->assertNoAccessibilityIssues();

        $page->refresh();
        awaitMounted($page);
        $page->assertAttribute($button, 'data-appearance', 'dark')->assertScript('document.documentElement.classList.contains("dark")', true);

        // System under a dark scheme: the server renders no dark class for it, so the head script
        // that runs before the body resolves it, and the first paint is already dark.
        $page->keys($button, ['Enter']);
        eventually(fn () => expect($page->script('document.cookie.split("; ").includes("appearance=system")'))->toBeTrue());
        $page->refresh();
        awaitMounted($page);

        $page->assertAttribute($button, 'data-appearance', 'system')
            ->assertScript('document.documentElement.classList.contains("dark")', true)
            ->assertScript('(() => { const head = [...document.head.children]; const script = head.findIndex((node) => node.tagName === "SCRIPT" && node.textContent.includes("prefers-color-scheme")); const sheet = head.findIndex((node) => node.matches(\'link[rel="stylesheet"], style\')); return script !== -1 && (sheet === -1 || script < sheet); })()', true);
    });
});

describe('the sidebar\'s scroll container', function () {
    // Headless Chromium hides native scrollbars, so the paint is asserted through the properties
    // that decide it: the vendored no-scrollbar utility and the inherited color-scheme.
    it('scrolls without a native scrollbar, and carries the page\'s color-scheme', function (string $mode, string $scheme) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check')->{$mode}()), 1440, 320);
        $content = '[data-slot="sidebar"]:not([data-mobile]) [data-slot="sidebar-content"]';
        $read = '(() => { const node = document.querySelector(\''.$content.'\'); const style = getComputedStyle(node); return { overflows: node.scrollHeight > node.clientHeight, overflowY: style.overflowY, scrollbarWidth: style.scrollbarWidth, colorScheme: style.colorScheme, root: getComputedStyle(document.documentElement).scrollbarWidth }; })()';

        expect($page->script($read))->toBe([
            'overflows' => true,
            'overflowY' => 'auto',
            'scrollbarWidth' => 'none',
            'colorScheme' => $scheme,
            // Positive control: a container without the utility keeps the native scrollbar.
            'root' => 'auto',
        ]);
    })->with(['light' => ['inLightMode', 'light'], 'dark' => ['inDarkMode', 'dark']]);
});

describe('the signed in reader\'s user menu and notifications', function () {
    it('opens the user menu from the keyboard with no theme rows beside the theme button, and scans it in both modes', function (string $mode) {
        User::factory()->create(['email' => 'reader@example.com', 'name' => 'Demo User']);
        $page = withoutMotion(visit('/oriel-check?as=reader@example.com')->{$mode}());
        $trigger = '[data-slot="shell-user-menu-trigger"]';

        $page->assertAttribute($trigger, 'aria-label', 'User menu: Demo User')
            ->assertSeeIn('[data-slot="shell-user-initials"]', 'DU')
            ->assertCount('[data-slot="shell-theme-switcher"]', 1)
            ->assertMissing('[data-testid="user-login"]');

        // The top bar's three icon buttons draw at one size.
        $sizes = $page->script('[...document.querySelectorAll(\'[data-slot="shell-header"] :is([data-slot="shell-notifications-trigger"], [data-slot="shell-theme-switcher"], [data-slot="shell-user-menu-trigger"])\')].map((node) => { const box = node.getBoundingClientRect(); return [box.width, box.height]; })');
        expect($sizes)->toBe([[36, 36], [36, 36], [36, 36]]);

        $page->keys($trigger, ['Enter']);
        eventually(fn () => expect($page->script('document.querySelector(\'[data-slot="shell-user-menu"]\')?.contains(document.activeElement) ?? false'))->toBeTrue());
        $page->assertSeeIn('[data-slot="shell-user-menu"] [data-slot="shell-user-menu-item"]', 'Profile')
            ->assertCount('[data-slot="shell-user-menu"] [role="menuitemradio"]', 0);
        // The menu is non modal, so nothing behind it is aria-hidden and the ordinary scan covers the page.
        $page->assertNoAccessibilityIssues();

        $page->keys(':focus', ['Escape']);
        eventually(fn () => expect($page->script('document.activeElement?.dataset.slot'))->toBe('shell-user-menu-trigger'));
    })->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

    it('draws a one word reader\'s single initial at a contrast axe passes when nothing covers it', function (string $mode) {
        User::factory()->create(['email' => 'reader@example.com', 'name' => 'Ada']);
        $page = withoutMotion(visit('/oriel-check?as=reader@example.com')->{$mode}());

        $page->assertSeeIn('[data-slot="shell-user-initials"]', 'A');

        expect(axeRule($page, 'color-contrast', '[data-slot="shell-user-initials"]'))->toBe(['violations' => [], 'passes' => 1]);
    })->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

    it('opens the notifications slide over, traps focus in it, closes one and clears the rest, returning focus to the bell', function (string $mode) {
        $reader = User::factory()->create(['email' => 'reader@example.com']);
        Notification::make()->title('Order shipped')->success()->sendToDatabase($reader);
        Notification::make()->title('Invoice paid')->sendToDatabase($reader);
        $page = withoutMotion(visit('/oriel-check?as=reader@example.com')->{$mode}());
        $bell = '[data-slot="shell-notifications-trigger"]';
        $panel = '[data-slot="shell-notifications"]';

        $page->assertAttribute($bell, 'aria-label', 'Notifications, 2')
            ->assertMissing('[data-testid="notification-bell"]')
            ->click($bell);
        awaitDialogOpen($page);
        $page->assertCount('[data-slot="shell-notification"]', 2);
        assertOpenOverlayAccessible($page, $panel);

        for ($i = 0; $i < 8; $i++) {
            $page->keys(':focus', ['Tab']);
            expect($page->script('document.querySelector(\''.$panel.'\').contains(document.activeElement)'))->toBeTrue("Tab step {$i} left the panel");
        }

        $page->click('[data-slot="shell-notification-close"][aria-label="Close: Invoice paid"]');
        eventually(fn () => expect($page->script('document.querySelectorAll(\'[data-slot="shell-notification"]\').length'))->toBe(1));
        expect($reader->notifications()->pluck('data')->pluck('title')->all())->toBe(['Order shipped']);

        $page->click('[data-slot="shell-notifications-clear"]');
        $page->assertSeeIn($panel, 'No notifications')->assertSeeIn($panel, 'Please check again later.');
        expect($reader->notifications()->count())->toBe(0);
        assertOpenOverlayAccessible($page, $panel);

        $page->keys(':focus', ['Escape']);
        awaitDialogClosed($page);
        eventually(fn () => expect($page->script('document.activeElement?.dataset.slot'))->toBe('shell-notifications-trigger'));
        $page->assertAttribute($bell, 'aria-label', 'Notifications');
    })->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

    it('runs a stored View action: marks its notification read before visiting its url, scanned with the action drawn', function (string $mode) {
        $reader = User::factory()->create(['email' => 'reader@example.com']);
        Notification::make()->title('New order')->body('Ada Lovelace ordered 3 products.')
            ->actions([Action::make('View')->url('/oriel-form')->markAsRead()])
            ->sendToDatabase($reader);
        $id = $reader->notifications()->sole()->id;
        $page = withoutMotion(visit('/oriel-check?as=reader@example.com')->{$mode}());
        $item = '[data-slot="shell-notification"]';

        $page->click('[data-slot="shell-notifications-trigger"]');
        awaitDialogOpen($page);
        $page->assertPresent($item.'[data-unread]')->assertSeeIn($item.' [data-slot="shell-notification-actions"]', 'View');
        assertOpenOverlayAccessible($page, '[data-slot="shell-notifications"]');

        $page->script(shellRecordRequests());
        $page->click($item.' [data-slot="shell-notification-actions"] >> text=View');

        eventually(fn () => expect($page->script('window.__shellRequests.map((r) => [r.method, new URL(r.url, location.href).pathname])'))
            ->toBe([['POST', "/oriel/notifications/{$id}/mark-as-read"], ['GET', '/oriel-form']]));
        $page->assertPathIs('/oriel-form');
        expect($reader->notifications()->sole()->read_at)->not->toBeNull();
        awaitDialogClosed($page);

        $page->click('[data-slot="shell-notifications-trigger"]');
        awaitDialogOpen($page);
        $page->assertPresent($item)->assertMissing($item.'[data-unread]');
    })->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

    it('runs a stored postToUrl action: the browser follows the answer to its url with a POST, the CSRF header sent', function (string $mode) {
        $reader = User::factory()->create(['email' => 'reader@example.com']);
        $demo = User::factory()->create(['email' => DemoNotifiable::EMAIL]);
        Notification::make()->title('Backup finished')->sendToDatabase($demo);
        Notification::make()->title('Unread mail')->body('Mark everything read.')
            ->actions([Action::make('Mark all')->url('/oriel-notifications/read-all')->postToUrl()])
            ->sendToDatabase($reader);
        $id = $reader->notifications()->sole()->id;
        $page = withoutMotion(visit('/oriel-check?as=reader@example.com')->{$mode}());
        $item = '[data-slot="shell-notification"]';

        $page->click('[data-slot="shell-notifications-trigger"]');
        awaitDialogOpen($page);
        assertOpenOverlayAccessible($page, '[data-slot="shell-notifications"]');
        $page->script(<<<'JS'
            (() => {
                window.__posts = [];
                const open = XMLHttpRequest.prototype.open;
                const header = XMLHttpRequest.prototype.setRequestHeader;
                const send = XMLHttpRequest.prototype.send;
                XMLHttpRequest.prototype.open = function (method, url) { this.__post = { method: String(method).toUpperCase(), url: new URL(String(url), location.href).pathname, xsrf: false }; return open.apply(this, arguments); };
                XMLHttpRequest.prototype.setRequestHeader = function (name, value) { if (this.__post && String(name).toLowerCase() === 'x-xsrf-token' && value !== '') this.__post.xsrf = true; return header.apply(this, arguments); };
                XMLHttpRequest.prototype.send = function () { if (this.__post && this.__post.method === 'POST') window.__posts.push(this.__post); return send.apply(this, arguments); };
            })()
        JS);

        $page->click($item.' [data-slot="shell-notification-actions"] >> text=Mark all');

        eventually(fn () => expect($page->script('window.__posts.map((r) => [r.method, r.url, r.xsrf])'))->toBe([['POST', "/oriel/notifications/{$id}/actions/0", true]]));
        // The answer is a 307 to the url, which the browser follows as a POST; a GET there marks nothing, so only a followed POST marks the demo account's mail read.
        eventually(fn () => expect($demo->notifications()->whereNull('read_at')->count())->toBe(0));
    })->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

    it('runs a stored dispatch action: a window listener hears its event with its data', function () {
        $reader = User::factory()->create(['email' => 'reader@example.com']);
        Notification::make()->title('Report ready')
            ->actions([Action::make('Refresh')->dispatch('report-refreshed', ['report' => 7])])
            ->sendToDatabase($reader);
        $page = withoutMotion(visit('/oriel-check?as=reader@example.com')->inLightMode());

        $page->script('window.__heard = []; window.addEventListener("report-refreshed", (event) => window.__heard.push(event.detail));');
        $page->click('[data-slot="shell-notifications-trigger"]');
        awaitDialogOpen($page);
        $page->click('[data-slot="shell-notification"] [data-slot="shell-notification-actions"] >> text=Refresh');

        eventually(fn () => expect($page->script('window.__heard'))->toBe([['report' => 7]]));
    });
});

describe('the search results panel (R9)', function () {
    it('opens at least 24rem wide from the 16rem sidebar, inside the viewport and unclipped', function () {
        Project::factory()->create(['name' => 'Novaline Rollout']);
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check')->inLightMode()), 1440, 900);

        $page->type(SHELL_SEARCH, 'Novaline')->waitForText('Novaline Rollout');

        $panel = shellBox($page, '[data-slot="global-search-results"]');

        expect($panel['width'])->toBeGreaterThanOrEqual(384)
            ->and($panel['x'])->toBeGreaterThanOrEqual(0)
            ->and($panel['right'])->toBeLessThanOrEqual(1440)
            ->and($panel['bottom'])->toBeLessThanOrEqual(900)
            ->and($page->script('(() => { const p = document.querySelector(\'[data-slot="global-search-results"]\'); const b = p.getBoundingClientRect(); return p.contains(document.elementFromPoint(b.right - 2, b.bottom - 2)); })()'))->toBeTrue();
    });
});

describe('accessibility', function () {
    it('passes axe expanded and in the rail', function (string $mode) {
        seedShellNotifications();
        $page = withoutMotion(visit('/oriel-check')->{$mode}());

        $page->assertNoAccessibilityIssues();
        shellCollapse($page)->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);

    it('passes axe on a phone with the sheet open', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check')->{$mode}()), 390, 844);

        $page->assertNoAccessibilityIssues();
        $page->click(SHELL_TRIGGER);
        awaitDialogOpen($page);
        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);

    // The falsifier for the gate's scrolled out navigation exception: the items axe could not
    // resolve below the sidebar's scroll box are measured, and pass, once scrolled into it.
    it('measures the contrast of the navigation it excused once scrolled into view', function (string $mode) {
        $page = withAxe(withoutMotion(visit('/oriel-form')->{$mode}()));

        $outOfView = settledScript($page, <<<'JS'
            (async () => {
                const result = await window.axe.run({ runOnly: ['color-contrast'] });
                return result.incomplete.flatMap((finding) => finding.nodes)
                    .filter((node) => node.any.some((check) => check.data && ['elmPartiallyObscured', 'shortTextContent'].includes(check.data.messageKey)))
                    .map((node) => node.target[0])
                    .filter((target) => document.querySelector(target).closest('[data-slot="shell-navigation"]') !== null);
            })()
        JS, AXE_SCAN_TIMEOUT);

        expect($outOfView)->not->toBeEmpty();

        // The recorder the gate matches on places every excused item out of the box, and a visible one inside it.
        $outside = ['inSidebar' => true, 'inShellNavigation' => true, 'outsideSidebarScrollBox' => true];
        expect($page->script(json_encode($outOfView).'.map((target) => window.__orielAxePlace([target]))'))
            ->toBe(array_fill(0, count($outOfView), $outside))
            ->and($page->script('window.__orielAxePlace([\'a[data-slot="shell-item"][href="/shop"]\'])'))
            ->toBe([...$outside, 'outsideSidebarScrollBox' => false]);

        // Each in turn, since the excused items can run longer than the box shows at once.
        $measured = settledScript($page, '(async (targets) => {
            const measured = [];
            for (const target of targets) {
                document.querySelector(target).scrollIntoView({ block: "nearest" });
                const result = await window.axe.run({ include: [[target]] }, { runOnly: ["color-contrast"] });
                measured.push(...result.passes.flatMap((rule) => rule.nodes).map((node) => node.target[0]));
            }
            return measured;
        })('.json_encode($outOfView).')', AXE_SCAN_TIMEOUT);

        expect(array_values(array_diff($outOfView, $measured)))->toBe([]);
    })->with(['inLightMode', 'inDarkMode']);

    it('passes axe with the search results open', function (string $mode) {
        Project::factory()->create(['name' => 'Novaline Rollout']);
        $page = withoutMotion(visit('/oriel-check')->{$mode}());

        $page->type(SHELL_SEARCH, 'Novaline')->waitForText('Novaline Rollout')
            ->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    })->with(['inLightMode', 'inDarkMode']);
});

/**
 * The shell's content limit (ADR-0173) measured at the wrapper itself: its width, and its offsets
 * from the edges of the shell content's box once the padding is taken off.
 *
 * @return array{width: float, left: float, right: float, inner: float}
 */
function shellContentLimit($page): array
{
    return $page->script('(() => {
        const box = document.querySelector(\'[data-slot="shell-content"]\');
        const limit = document.querySelector(\'[data-slot="shell-content-limit"]\').getBoundingClientRect();
        const outer = box.getBoundingClientRect();
        const style = getComputedStyle(box);
        const left = outer.left + parseFloat(style.paddingLeft);
        const right = outer.right - parseFloat(style.paddingRight);

        return { width: limit.width, left: limit.left - left, right: right - limit.right, inner: right - left };
    })()');
}

describe('the content limit', function () {
    it('holds the main area to 80rem and centres it in the inset on a wide screen, and a page declaring Full spans the inset', function (string $mode) {
        $page = resizeAndSettle(withoutMotion(visit('/oriel-check')->{$mode}()), 1920, 1080);
        $limited = shellContentLimit($page);

        expect($limited['inner'])->toBeGreaterThan(1280.0)
            ->and($limited['width'])->toBeLessThanOrEqual(1280.5)
            ->and($limited['width'])->toBeGreaterThan(1200.0)
            ->and($limited['left'])->toBeGreaterThan(0.0)
            ->and(abs($limited['left'] - $limited['right']))->toBeLessThan(1.0);
        expect(shellBox($page, '[data-slot="shell-header"]')['width'])->toBe(shellBox($page, '[data-slot="shell-content"]')['width']);

        $fullPage = resizeAndSettle(withoutMotion(visit('/oriel-content-width')->{$mode}()), 1920, 1080);
        $full = shellContentLimit($fullPage);

        expect($full['width'])->toBeGreaterThan(1280.5)
            ->and(abs($full['width'] - $full['inner']))->toBeLessThan(1.0)
            ->and($full['left'])->toBeLessThan(1.0);
        $page->assertNoAccessibilityIssues();
        $fullPage->assertNoAccessibilityIssues();
    })->with(['inLightMode', 'inDarkMode']);
});
