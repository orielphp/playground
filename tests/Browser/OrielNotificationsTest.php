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

    // Distinct timestamps, newest first in the order the titles were sent, because
    // the table declares `[nullness(read_at), 'created_at' => 'desc']` and four
    // notifications written in one test share a created_at to the second. That tie
    // used to be resolved by whatever order sqlite returned, and the ADR-0053 key
    // tiebreaker now resolves it by PRIMARY KEY, which for a database notification
    // is a UUID: stable, and arbitrary. So the demo data states its own order rather
    // than leaning on either.
    foreach (['Nightly backup finished', 'Adapter drift detected', 'Deployment failed', 'Weekly digest'] as $index => $title) {
        $demo->notifications()->where('data->title', $title)->sole()
            ->forceFill(['created_at' => now()->subMinutes($index)])
            ->save();
    }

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

/**
 * The ordering-composition fixture (ADR-0038). Four rows whose RECEIVED order
 * disagrees with the inbox order: the newest row is the read one, so the
 * relation's own ->latest() winning would be visible on screen.
 */
function seedNotificationOrdering(): User
{
    $demo = User::factory()->create(['email' => DemoNotifiable::EMAIL, 'name' => 'Ada Lovelace']);

    $rows = [
        'Oldest unread' => ['2026-07-21 09:00:00', null],
        'Newest unread' => ['2026-07-22 09:00:00', null],
        'Oldest read' => ['2026-07-23 09:00:00', '2026-07-26 10:00:00'],
        'Newest read' => ['2026-07-24 09:00:00', '2026-07-26 10:00:00'],
    ];

    foreach ($rows as $title => [$createdAt, $readAt]) {
        Notification::make()->title($title)->sendToDatabase($demo);

        $demo->notifications()->where('data->title', $title)->sole()
            ->forceFill(['created_at' => $createdAt, 'read_at' => $readAt])
            ->save();
    }

    return $demo;
}

it('orders unread first and newest within, and keeps the tiebreaker when sorted', function () {
    seedNotificationOrdering();

    $page = withoutMotion(visit('/oriel-notifications')->inLightMode());

    // The declared composite order, on screen: unread group first, newest
    // inside each group. A surviving base ->latest() would lead with
    // "Newest read", which is exactly what the removed reorder() workaround
    // used to prevent.
    // The row anchor is the first text column (ADR-0033 precedence), which here
    // is the notification title, so reading the anchors reads the row order.
    $titles = fn (): array => array_map(
        trim(...),
        $page->script('Array.from(document.querySelectorAll(\'[data-slot="table-layout-row"] a\')).map((a) => a.textContent)'),
    );

    expect($titles())->toBe(['Newest unread', 'Oldest unread', 'Newest read', 'Oldest read']);

    // Now sort by read state descending, from the control that replaced the
    // header in columns-layout mode. The two read rows TIE on read_at, so only
    // the declared created_at tiebreaker can order them, and the same holds for
    // the unread pair beneath.
    // The control already REFLECTS the declared primary: "Read" is the checked
    // option before anything is clicked, which is what makes the composite order
    // legible in a mode with no header to carry an arrow. So the reader's move
    // here is the direction, and it is enough to prove the composition, because
    // flipping it puts the tied read pair first.
    $page->click('[data-slot="table-sort-column"]')
        ->assertVisible('[data-slot="table-sort-column"][aria-expanded="true"]')
        ->keys('[data-slot="table-sort-column"]', 'Escape')
        ->click('[data-slot="table-sort-direction"]')
        ->click('Descending')
        ->assertQueryStringHas('sort', '-read_at')
        ->assertNoJavaScriptErrors();

    expect($titles())->toBe(['Newest read', 'Oldest read', 'Newest unread', 'Oldest unread']);
});

it('passes accessibility with a composed sort applied, in both modes', function () {
    seedNotificationOrdering();

    foreach ([visit('/oriel-notifications?sort=-read_at')->inLightMode(), visit('/oriel-notifications?sort=-read_at')->inDarkMode()] as $visit) {
        withoutMotion($visit)
            ->assertSee('Newest read')
            // The sort control reflects the URL rather than sitting at its
            // default, which is what makes the state shareable.
            ->assertVisible('[data-slot="table-sort-direction"]')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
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

// ADR-0040 T2: this table declines the cross-page offer, and its bulk action
// clears the selection once it has run.

it('offers no cross-page select-all, because the table declined it', function () {
    seedNotificationDemo();

    withoutMotion(visit('/oriel-notifications')->inLightMode())
        ->click(NOTIFICATION_FIRST_ROW_CHECKBOX)
        ->assertSeeIn('[data-slot="table-selection-count"]', '1 selected')
        // The suppression. Its positive control is the users table, which under
        // the same one-row selection does render the offer (OrielUsersTest).
        ->assertNotPresent('[data-slot="table-select-all-matching"]')
        ->assertNoJavaScriptErrors();
});

it('clears the selection after marking as read, because the action asked to', function () {
    seedNotificationDemo();

    withoutMotion(visit('/oriel-notifications')->inLightMode())
        ->click(NOTIFICATION_SELECT_PAGE)
        ->assertSeeIn('[data-slot="table-selection-count"]', '4 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Mark as read')
        ->assertVisible('[data-sonner-toast]')
        // deselectRecordsAfterCompletion() cleared it on the success branch, so
        // the banner is gone rather than offering to re-read the same rows.
        ->assertNotPresent('[data-slot="table-selection-count"]')
        ->assertNoJavaScriptErrors();
});

it('reads unread first and newest within on screen, and returns there after a sort', function () {
    // ADR-0045 on screen. The fixture's read pair now has DISTINCT read times
    // that disagree with their arrival order, which is the case the ADR-0038
    // composite could not order: under it the read group listed by read time.
    // The property asserted is the visible row sequence (rule 11).
    $demo = User::factory()->create(['email' => DemoNotifiable::EMAIL, 'name' => 'Ada Lovelace']);

    $rows = [
        'Oldest unread' => ['2026-07-21 09:00:00', null],
        'Newest unread' => ['2026-07-22 09:00:00', null],
        // Read LAST but arrived FIRST, so read order and arrival order disagree.
        'Oldest read' => ['2026-07-23 09:00:00', '2026-07-26 18:00:00'],
        'Newest read' => ['2026-07-24 09:00:00', '2026-07-26 08:00:00'],
    ];

    foreach ($rows as $title => [$createdAt, $readAt]) {
        Notification::make()->title($title)->sendToDatabase($demo);

        $demo->notifications()->where('data->title', $title)->sole()
            ->forceFill(['created_at' => $createdAt, 'read_at' => $readAt])
            ->save();
    }

    $page = withoutMotion(visit('/oriel-notifications')->inLightMode());

    // The row anchor is the first text column (ADR-0033 precedence), which here
    // is the title, so reading the anchors reads the row order.
    $titles = fn (): array => array_map(
        trim(...),
        $page->script('Array.from(document.querySelectorAll(\'[data-slot="table-layout-row"] a\')).map((a) => a.textContent)'),
    );

    // Unread first, then NEWEST THROUGHOUT: the read pair is ordered by arrival
    // rather than by when it was read. Under the ADR-0038 order this read
    // ['Newest unread', 'Oldest unread', 'Newest read', 'Oldest read'] only
    // because both read rows shared one read_at; with distinct ones it read
    // ['…', '…', 'Newest read', 'Oldest read'] for the wrong reason.
    expect($titles())->toBe(['Newest unread', 'Oldest unread', 'Newest read', 'Oldest read']);

    // A clicked sort still REPLACES the expression primary (ADR-0038 O1), and
    // the declared created_at pair stays behind it as the tiebreaker.
    $page->click('[data-slot="table-sort-column"]')
        ->assertVisible('[data-slot="table-sort-column"][aria-expanded="true"]')
        ->keys('[data-slot="table-sort-column"]', 'Escape')
        ->click('[data-slot="table-sort-direction"]')
        ->click('Descending')
        ->assertQueryStringHas('sort', '-read_at')
        ->assertNoJavaScriptErrors();

    // read_at desc puts the valued rows first, and SQLite sorts nulls last
    // descending; the read pair is ordered by their distinct read_at values,
    // which is what a plain clicked sort means.
    expect($titles())->toBe(['Oldest read', 'Newest read', 'Newest unread', 'Oldest unread']);

    // And back. The clicked order above is observably NOT the default, so
    // arriving with no sort at all has something to return from.
    //
    // Deliberately not asserted by clicking Ascending: read_at asc happens to
    // coincide with the expression default on this fixture (nulls sort first
    // ascending in SQLite, and the read pair's read order matches its arrival
    // order in that direction), so a "differs from default" assertion there
    // would have been vacuous. Round-tripping through a sortless visit is the
    // property that actually holds.
    $returned = withoutMotion(visit('/oriel-notifications')->inLightMode());

    expect(array_map(
        trim(...),
        $returned->script('Array.from(document.querySelectorAll(\'[data-slot="table-layout-row"] a\')).map((a) => a.textContent)'),
    ))->toBe(['Newest unread', 'Oldest unread', 'Newest read', 'Oldest read']);

    $returned->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('passes accessibility with the expression order applied, in dark mode too', function () {
    seedNotificationDemo();

    foreach ([visit('/oriel-notifications')->inLightMode(), visit('/oriel-notifications')->inDarkMode()] as $visit) {
        withoutMotion($visit)
            ->assertSee('Deployment failed')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

// ADR-0082, the table-level chrome. Rule 9 governs the timing half: what
// searchOnBlur() changes is the REQUEST the client makes, not the DOM the
// server returns, so typing and reading the rows back would pass on a table
// that navigated on every keystroke. The URL is what is asserted.
it('searches on blur rather than as the reader types, and names the box in its own words', function () {
    seedNotificationDemo();

    $page = withoutMotion(visit('/oriel-notifications')->inLightMode());

    // searchPlaceholder() replaces the localized string in place, so one value
    // serves the placeholder AND the accessible name.
    $box = $page->script(
        '(() => { const i = document.querySelector(\'[data-slot="table-search"] input\');'
        .' return { placeholder: i.getAttribute("placeholder"), label: i.getAttribute("aria-label") }; })()',
    );

    expect($box['placeholder'])->toBe('Find a notification')
        ->and($box['label'])->toBe('Find a notification');

    // Typing writes nothing to the URL. The wait is 900ms on this table, so the
    // read below is deliberately taken after longer than that: a debounce that
    // had merely not elapsed would fire during it and fail this assertion,
    // which is what stops the pin passing on a slow table rather than a
    // blur-committing one.
    $page->fill('[data-slot="table-search"] input', 'backup');

    $duringTyping = $page->script(
        '(() => new Promise((r) => setTimeout(() => r({ search: new URL(location.href).searchParams.get("search") }), 1400)))()',
    );

    expect($duringTyping['search'])->toBeNull();

    // Blur commits it once.
    // Enter commits too, which is the path a reader who has finished typing
    // actually takes; `keys()` sends a real key press rather than a synthetic
    // event, so the renderer's own handler is what runs.
    $page->keys('[data-slot="table-search"] input', 'Enter');

    $afterBlur = $page->script(
        '(() => new Promise((r) => setTimeout(() => r({ search: new URL(location.href).searchParams.get("search") }), 600)))()',
    );

    expect($afterBlur['search'])->toBe('backup');

    // And the blur path itself, which is the member's own name. A second term
    // typed and then blurred commits without an Enter, so both routes out of
    // the box are pinned rather than only the one the first half took.
    $page->fill('[data-slot="table-search"] input', 'digest');

    $afterRealBlur = $page->script(
        '(() => { document.querySelector(\'[data-slot="table-search"] input\').blur();'
        .' return new Promise((r) => setTimeout(() => r({ search: new URL(location.href).searchParams.get("search") }), 600)); })()',
    );

    expect($afterRealBlur['search'])->toBe('digest');

    $page->assertNoJavaScriptErrors();
});

it('draws the author empty state with its icon when the table has no rows at all', function () {
    // No seed: the demo account exists with nothing in its inbox, which is the
    // branch the author's heading and icon are for.
    User::factory()->create(['email' => DemoNotifiable::EMAIL, 'name' => 'Ada Lovelace']);

    $page = withoutMotion(visit('/oriel-notifications')->inLightMode());

    $empty = $page->script(
        '(() => {'
        .' const state = document.querySelector(\'[data-slot="table-empty-state"]\');'
        .' const icon = document.querySelector(\'[data-slot="table-empty-icon"]\');'
        .' return {'
        .'  authored: !!state,'
        .'  filtered: !!document.querySelector(\'[data-slot="table-empty-filtered"]\'),'
        .'  iconHidden: icon ? icon.getAttribute("aria-hidden") : null,'
        .'  iconAbove: (icon && state) ? icon.getBoundingClientRect().top < state.querySelector("p").getBoundingClientRect().top : null,'
        .' };'
        .' })()',
    );

    expect($empty['authored'])->toBeTrue()
        // POSITIVE CONTROL: nothing filtered this table, so the other branch is
        // absent and this cannot be reading the wrong empty state.
        ->and($empty['filtered'])->toBeFalse()
        // The icon is decorative: the heading beneath carries the meaning.
        ->and($empty['iconHidden'])->toBe('true')
        // Painted position rather than DOM order, because a glyph that renders
        // below its heading is drawn wrong however the markup is nested.
        ->and($empty['iconAbove'])->toBeTrue();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('draws the empty state icon over the author heading, and the filtered state instead when a search emptied the table', function () {
    seedNotificationDemo();

    $page = withoutMotion(visit('/oriel-notifications')->inLightMode());

    // A search that matches nothing reaches the FILTERED empty state, which is
    // the table's own words and a reset control rather than the author's.
    $page->fill('[data-slot="table-search"] input', 'zzzzz')->keys('[data-slot="table-search"] input', 'Enter');

    $filtered = $page->script(
        '(() => new Promise((r) => setTimeout(() => r({'
        .'  filtered: !!document.querySelector(\'[data-slot="table-empty-filtered"]\'),'
        .'  authored: !!document.querySelector(\'[data-slot="table-empty-state"]\'),'
        .'  icon: !!document.querySelector(\'[data-slot="table-empty-icon"]\'),'
        .' }), 900)))()',
    );

    expect($filtered['filtered'])->toBeTrue()
        // POSITIVE CONTROL for the split: the author's state and its icon are
        // NOT what a filtered-empty table draws, which is the whole reason the
        // two branches exist.
        ->and($filtered['authored'])->toBeFalse()
        ->and($filtered['icon'])->toBeFalse();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});
