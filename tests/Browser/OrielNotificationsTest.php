<?php

use App\Models\User;
use App\Support\DemoNotifiable;
use Oriel\Oriel\Notifications\Notification;

// ADR-0035 N5 as built: the database-notifications reader driven for real. The
// reader is composed entirely from shipped builders, so what these prove is the
// composition, not new chrome: unread rows read as unread, the bulk action and
// the toolbar action move read state, the count in the app's own nav badge
// follows, and the ternary filter cycles.

// The three selectors below moved with ADR-0034 L1, and the move IS the
// feature: columns-layout mode renders a record list, so there is no <tbody>
// and no <tr> to select. Only the selectors changed; every assertion made
// through them is the one that was written for the headed table.
const UNREAD_BADGE = '[data-testid="unread-badge"]';
const NOTIFICATION_LIST = '[data-slot="table-layout-list"]';
const NOTIFICATION_ROWS = '[data-slot="table-layout-list"] [data-slot="table-layout-row"]';
const NOTIFICATION_SELECT_PAGE = '[data-slot="table-select-page"]';
const NOTIFICATION_FIRST_ROW_CHECKBOX = '[data-slot="table-layout-list"] [data-slot="table-layout-row"]:first-child [data-slot="table-select-row"]';

/** The demo notifiable with a fixed unread/read mix: three unread, one read. */
function seedNotificationDemo(): User
{
    $demo = User::factory()->create(['email' => DemoNotifiable::EMAIL, 'name' => 'Ada Lovelace']);

    Notification::make()->title('Nightly backup finished')->body('1,284 records archived.')->success()->sendToDatabase($demo);
    Notification::make()->title('Adapter drift detected')->body('Two components use an undefined variant.')->warning()->sendToDatabase($demo);
    Notification::make()->title('Deployment failed')->body('Rolled back at the migration step.')->danger()->sendToDatabase($demo);
    Notification::make()->title('Weekly digest')->info()->sendToDatabase($demo);

    $demo->notifications()->where('data->title', 'Weekly digest')->sole()->markAsRead();

    return $demo;
}

it('distinguishes unread rows from read ones, and puts them first', function () {
    seedNotificationDemo();

    withoutMotion(visit('/oriel-notifications')->inLightMode())
        ->assertSee('Nightly backup finished')
        // Read state is a badge off the real read_at column, and unread sorts
        // first because NULL is lowest ascending.
        ->assertSeeIn(NOTIFICATION_ROWS.':nth-child(1)', 'Unread')
        ->assertSeeIn(NOTIFICATION_ROWS.':nth-child(4)', 'Read')
        ->assertSeeIn(NOTIFICATION_ROWS.':nth-child(4)', 'Weekly digest')
        ->assertNoJavaScriptErrors();
});

it('shows the app-level unread badge in the nav and drops it as rows are read', function () {
    seedNotificationDemo();

    withoutMotion(visit('/oriel-notifications')->inLightMode())
        // DB5: the badge is the application's own, painted from its own shared
        // prop. Oriel ships no bell.
        ->assertSeeIn(UNREAD_BADGE, '3')
        ->click(NOTIFICATION_FIRST_ROW_CHECKBOX)
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Mark as read')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('1 notification marked as read')
        ->assertSeeIn(UNREAD_BADGE, '2')
        ->assertNoJavaScriptErrors();
});

it('marks two selected rows as read, updating the rows, the toast, and the count', function () {
    seedNotificationDemo();

    $page = withoutMotion(visit('/oriel-notifications')->inLightMode())
        ->assertSeeIn(UNREAD_BADGE, '3')
        ->click(NOTIFICATION_ROWS.':nth-child(1) [data-slot="table-select-row"]')
        ->click(NOTIFICATION_ROWS.':nth-child(2) [data-slot="table-select-row"]')
        ->assertSeeIn('[data-slot="table-selection-count"]', '2 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Mark as read')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('2 notifications marked as read')
        ->assertSeeIn(UNREAD_BADGE, '1');

    // One unread left, and it is at the top: the rows themselves moved, not
    // just the count.
    $page->assertSeeIn(NOTIFICATION_ROWS.':nth-child(1)', 'Unread')
        ->assertSeeIn(NOTIFICATION_ROWS.':nth-child(2)', 'Read')
        ->assertNoJavaScriptErrors();
});

it('clears every unread row through the mark-all toolbar action and removes the badge', function () {
    seedNotificationDemo();

    withoutMotion(visit('/oriel-notifications')->inLightMode())
        ->assertSeeIn(UNREAD_BADGE, '3')
        ->click('Mark all as read')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('3 notifications marked as read')
        // No unread left, so the badge is gone entirely rather than showing 0.
        ->assertMissing(UNREAD_BADGE)
        ->assertDontSeeIn(NOTIFICATION_ROWS.':nth-child(1)', 'Unread')
        ->assertNoJavaScriptErrors();
});

it('cycles the read-state ternary filter through all three states', function () {
    seedNotificationDemo();

    // Deferred by default (ADR-0030 D5), so each state needs its own Apply.
    withoutMotion(visit('/oriel-notifications')->inLightMode())
        // Blank: every row.
        ->assertSee('Weekly digest')
        ->assertSee('Deployment failed')
        // True: read only, which is whereNotNull('read_at').
        ->click('[data-slot="table-filters-trigger"]')
        ->click('[aria-label="Read state"]')
        ->click('Already read')
        ->click('[data-slot="table-filters-apply"]')
        ->assertSee('Weekly digest')
        ->assertDontSee('Deployment failed')
        // False: whereNull, which is Laravel's own definition of unread.
        ->click('[data-slot="table-filters-trigger"]')
        ->click('[aria-label="Read state"]')
        ->click('Still unread')
        ->click('[data-slot="table-filters-apply"]')
        ->assertSee('Deployment failed')
        ->assertDontSee('Weekly digest')
        // Blank again.
        ->click('[data-slot="table-filters-trigger"]')
        ->click('[aria-label="Read state"]')
        ->click('All notifications')
        ->click('[data-slot="table-filters-apply"]')
        ->assertSee('Weekly digest')
        ->assertSee('Deployment failed')
        ->assertNoJavaScriptErrors();
});

// ---- ADR-0034 L1: columns-layout mode ----

it('renders a record list with no header row and no column manager', function () {
    seedNotificationDemo();

    $page = withoutMotion(visit('/oriel-notifications')->inLightMode());

    $shape = $page->script(<<<'JS'
        ({
            tables: document.querySelectorAll('table').length,
            heads: document.querySelectorAll('thead').length,
            headerCells: document.querySelectorAll('th').length,
            rows: document.querySelectorAll('[data-slot="table-layout-row"]').length,
            listRole: document.querySelector('[data-slot="table-layout-list"]')?.getAttribute('role'),
            manager: document.querySelectorAll('[data-slot="table-column-manager-trigger"]').length,
            grips: document.querySelectorAll('[data-oriel-reorder-handle]').length,
        })
    JS);

    // The mode is the absence of a table, not a table missing its header.
    expect($shape['tables'])->toBe(0)
        ->and($shape['heads'])->toBe(0)
        ->and($shape['headerCells'])->toBe(0)
        ->and($shape['rows'])->toBe(4)
        ->and($shape['listRole'])->toBe('list')
        // Suppressed, not merely unrequested: v5 leaves a dead trigger here.
        ->and($shape['manager'])->toBe(0)
        ->and($shape['grips'])->toBe(0);

    $page->assertNoJavaScriptErrors();
});

it('reflows the split side by side at wide and stacked at narrow', function () {
    seedNotificationDemo();

    // Rule 3(c): computed geometry, never presence. from('sm') is 640px, so the
    // same markup has to paint two different layouts either side of it. There is
    // no header to align against in this mode, so the assertion targets the
    // row's own internal axis.
    $page = withoutMotion(visit('/oriel-notifications')->inLightMode())->resize(390, 844);

    $narrow = $page->script(
        "getComputedStyle(document.querySelector('[data-oriel-container=\"split\"]')).flexDirection"
    );

    expect($narrow)->toBe('column');

    $page->resize(1280, 900);

    $wide = $page->script(
        "getComputedStyle(document.querySelector('[data-oriel-container=\"split\"]')).flexDirection"
    );

    expect($wide)->toBe('row');
});

it('paints the stack rhythm its space() tier asks for', function () {
    seedNotificationDemo();

    $page = withoutMotion(visit('/oriel-notifications')->inLightMode())->resize(1280, 900);

    $gaps = $page->script(<<<'JS'
        Array.from(document.querySelectorAll('[data-oriel-container="split"]:first-of-type [data-oriel-container="stack"]'))
            .slice(0, 2)
            .map((stack) => getComputedStyle(stack).rowGap)
    JS);

    // space(1) resolves to gap-1, which is 0.25rem at the default root size.
    expect($gaps)->toBe(['4px', '4px']);
});

it('keeps the trailing stack at its natural width so the title block takes the slack', function () {
    seedNotificationDemo();

    $page = withoutMotion(visit('/oriel-notifications')->inLightMode())->resize(1280, 900);

    $widths = $page->script(<<<'JS'
        Array.from(document.querySelectorAll('[data-oriel-container="split"]:first-of-type > [data-oriel-container="stack"]'))
            .map((stack) => Math.round(stack.getBoundingClientRect().width))
    JS);

    // grow(false) on the trailing block is the whole point: without it the two
    // stacks split the row evenly and the timestamps float in dead space.
    expect($widths[0])->toBeGreaterThan($widths[1] * 2);
});

it('anchors the descended text child, with no nested anchor anywhere in the row', function () {
    seedNotificationDemo();

    $page = withoutMotion(visit('/oriel-notifications')->inLightMode());

    $anchor = $page->script(<<<'JS'
        (() => {
            const row = document.querySelector('[data-slot="table-layout-row"]');
            const links = Array.from(row.querySelectorAll('a'));

            return {
                count: links.length,
                text: links[0]?.textContent?.trim(),
                href: links[0]?.getAttribute('href'),
                // The DOM walk the unit matrix cannot do: does any anchor in
                // this row contain another? v5 emits exactly that here.
                nested: links.some((link) => link.querySelector('a') !== null),
                // The anchor descended past the badges to the title, and the
                // checkbox and actions stayed outside it.
                anchorHoldsCheckbox: links.some((link) => link.querySelector('[data-slot="table-select-row"]') !== null),
            };
        })()
    JS);

    expect($anchor['text'])->toBe('Nightly backup finished')
        ->and($anchor['href'])->toContain('/oriel-notifications/')
        ->and($anchor['nested'])->toBeFalse()
        ->and($anchor['anchorHoldsCheckbox'])->toBeFalse();

    // And it actually goes there, without marking the notification read.
    $page->click('[data-slot="table-layout-row"]:first-child a')
        ->assertSee('Nightly backup finished')
        ->assertSee('Unread');
});

it('discloses the status panel from a real button and leaves it collapsed by default', function () {
    seedNotificationDemo();

    $page = withoutMotion(visit('/oriel-notifications')->inLightMode());

    $collapsed = $page->script(<<<'JS'
        (() => {
            const toggle = document.querySelector('[data-slot="table-row-details-toggle"]');
            const region = document.getElementById(toggle.getAttribute('aria-controls'));

            return {
                expanded: toggle.getAttribute('aria-expanded'),
                // The region exists while collapsed so aria-controls resolves;
                // only its visibility is toggled.
                present: region !== null,
                visible: region.offsetParent !== null,
            };
        })()
    JS);

    expect($collapsed['expanded'])->toBe('false')
        ->and($collapsed['present'])->toBeTrue()
        ->and($collapsed['visible'])->toBeFalse();

    $page->click('[data-slot="table-layout-row"]:first-child [data-slot="table-row-details-toggle"]');

    $open = $page->script(<<<'JS'
        (() => {
            const toggle = document.querySelector('[data-slot="table-row-details-toggle"]');
            const region = document.getElementById(toggle.getAttribute('aria-controls'));

            return { expanded: toggle.getAttribute('aria-expanded'), visible: region.offsetParent !== null };
        })()
    JS);

    expect($open['expanded'])->toBe('true')
        ->and($open['visible'])->toBeTrue();

    $page->assertSee('Success')->assertNoJavaScriptErrors();
});

it('sorts from the control that replaced the header', function () {
    seedNotificationDemo();

    $page = withoutMotion(visit('/oriel-notifications')->inLightMode());

    // Default order puts the three unread rows first.
    $page->assertSeeIn(NOTIFICATION_ROWS.':nth-child(1)', 'Unread');

    // "Received" rather than "Read": in this mode a column label appears
    // nowhere but the sort options, so it is unambiguous, whereas "Read" also
    // reads out of every row badge.
    $page->click('[data-slot="table-sort-column"]')
        ->click('Received')
        // The sort landed in the URL, which is what makes it bookmarkable and
        // what the ADR-0011 whitelist governs; the header that used to do this
        // is gone. Asserted through assertQueryStringHas rather than a script
        // read of location.href, which races the Inertia visit and reports the
        // pre-navigation URL.
        ->assertQueryStringHas('sort', 'created_at')
        ->assertNoJavaScriptErrors();

    // And the direction select appears only once a column is chosen.
    $page->assertVisible('[data-slot="table-sort-direction"]');
});

it('still selects and bulk-marks from a record list', function () {
    seedNotificationDemo();

    // The end-to-end path with no table element involved: the checkbox is a
    // sibling of the content rather than a cell, and everything downstream of
    // it (the banner, the bulk menu, the mode envelope) is untouched.
    withoutMotion(visit('/oriel-notifications')->inLightMode())
        ->assertSeeIn(UNREAD_BADGE, '3')
        ->click(NOTIFICATION_FIRST_ROW_CHECKBOX)
        ->assertSeeIn('[data-slot="table-selection-count"]', '1 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Mark as read')
        ->assertSee('1 notification marked as read')
        ->assertSeeIn(UNREAD_BADGE, '2')
        ->assertNoJavaScriptErrors();
});

it('passes accessibility in light mode', function () {
    seedNotificationDemo();

    withoutMotion(visit('/oriel-notifications')->inLightMode())
        ->assertSee('Nightly backup finished')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('passes accessibility in dark mode, with a selection made', function () {
    seedNotificationDemo();

    // The selection banner and the revealed bulk-action trigger are their own
    // axe target: a default-only scan never sees either.
    withoutMotion(visit('/oriel-notifications')->inDarkMode())
        ->assertSee('Nightly backup finished')
        ->click(NOTIFICATION_SELECT_PAGE)
        ->assertSeeIn('[data-slot="table-selection-count"]', '4 selected')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('passes accessibility with the status panel disclosed, in both modes', function () {
    seedNotificationDemo();

    // The disclosed panel is its own axe target: a default-only scan never sees
    // it, because the container ships collapsed.
    foreach ([true, false] as $light) {
        $visit = visit('/oriel-notifications');
        $page = withoutMotion($light ? $visit->inLightMode() : $visit->inDarkMode());

        $page->click('[data-slot="table-layout-row"]:first-child [data-slot="table-row-details-toggle"]')
            ->assertSee('Success')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

it('passes accessibility on the detail page the row anchor reaches, in both modes', function () {
    $demo = seedNotificationDemo();

    $id = $demo->notifications()->where('data->title', 'Nightly backup finished')->sole()->id;

    foreach ([true, false] as $light) {
        $visit = visit('/oriel-notifications/'.$id);

        withoutMotion($light ? $visit->inLightMode() : $visit->inDarkMode())
            ->assertSee('Nightly backup finished')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});
