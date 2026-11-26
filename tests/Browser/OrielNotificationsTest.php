<?php

use App\Models\User;
use App\Support\DemoNotifiable;
use Oriel\Oriel\Notifications\Notification;

// The database-notifications reader driven for real. The reader is composed entirely from shipped
// builders, so what these prove is the composition, not new chrome: the bulk action and the
// toolbar action move read state, and the count in the app's own nav badge follows. Each
// control's request is the renderer's tests/retired-oriel-notifications.test.ts, the server
// half tests/Feature/OrielNotificationsTest.php and OrielNotificationsChromeTest.php.

// Columns-layout mode renders a record list, so there is no <tbody> and no <tr> to select; the
// selectors below address the layout rows.
const UNREAD_BADGE = '[data-testid="unread-badge"]';
const NOTIFICATION_ROWS = '[data-slot="table-layout-list"] [data-slot="table-layout-row"]';
const NOTIFICATION_SELECT_PAGE = '[data-slot="table-select-page"]';

/** The demo notifiable with a fixed unread/read mix: three unread, one read. */
function seedNotificationDemo(): User
{
    $demo = User::factory()->create(['email' => DemoNotifiable::EMAIL, 'name' => 'Ada Lovelace']);

    Notification::make()->title('Nightly backup finished')->body('1,284 records archived.')->success()->sendToDatabase($demo);
    Notification::make()->title('Adapter drift detected')->body('Two components use an undefined variant.')->warning()->sendToDatabase($demo);
    Notification::make()->title('Deployment failed')->body('Rolled back at the migration step.')->danger()->sendToDatabase($demo);
    Notification::make()->title('Weekly digest')->info()->sendToDatabase($demo);

    $demo->notifications()->where('data->title', 'Weekly digest')->sole()->markAsRead();

    // Distinct timestamps, newest first in the order the titles were sent, because the table
    // declares `[nullness(read_at), 'created_at' => 'desc']` and four notifications written in one
    // test share a created_at to the second. The key tiebreaker would resolve that tie by primary
    // key, which for a database notification is a UUID: stable, and arbitrary. So the demo data
    // states its own order.
    foreach (['Nightly backup finished', 'Adapter drift detected', 'Deployment failed', 'Weekly digest'] as $index => $title) {
        $demo->notifications()->where('data->title', $title)->sole()
            ->forceFill(['created_at' => now()->subMinutes($index)])
            ->save();
    }

    return $demo;
}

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

it('reflows the split side by side at wide and stacked at narrow', function () {
    seedNotificationDemo();

    // Computed geometry, never presence. from('sm') is 640px, so the same markup has to paint two
    // different layouts either side of it. There is no header to align against in this mode, so
    // the assertion targets the row's own internal axis.
    $page = resizeAndSettle(withoutMotion(visit('/oriel-notifications')->inLightMode()), 390, 844);

    $narrow = $page->script(
        "getComputedStyle(document.querySelector('[data-oriel-container=\"split\"]')).flexDirection"
    );

    expect($narrow)->toBe('column');

    resizeAndSettle($page, 1280, 900);

    $wide = $page->script(
        "getComputedStyle(document.querySelector('[data-oriel-container=\"split\"]')).flexDirection"
    );

    expect($wide)->toBe('row');
});

it('paints the stack rhythm its space() tier asks for', function () {
    seedNotificationDemo();

    $page = resizeAndSettle(withoutMotion(visit('/oriel-notifications')->inLightMode()), 1280, 900);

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

    $page = resizeAndSettle(withoutMotion(visit('/oriel-notifications')->inLightMode()), 1280, 900);

    $widths = $page->script(<<<'JS'
        Array.from(document.querySelectorAll('[data-oriel-container="split"]:first-of-type > [data-oriel-container="stack"]'))
            .map((stack) => Math.round(stack.getBoundingClientRect().width))
    JS);

    // grow(false) on the trailing block is the whole point: without it the two
    // stacks split the row evenly and the timestamps float in dead space.
    expect($widths[0])->toBeGreaterThan($widths[1] * 2);
});

/**
 * The ordering-composition fixture. Four rows whose received order disagrees with the inbox order:
 * the newest row is the read one, so the relation's own ->latest() winning would be visible on
 * screen.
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

it('passes accessibility with the expression order applied, in dark mode too', function () {
    seedNotificationDemo();

    foreach ([visit('/oriel-notifications')->inLightMode(), visit('/oriel-notifications')->inDarkMode()] as $visit) {
        withoutMotion($visit)
            ->assertSee('Deployment failed')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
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

    // The search is a request, so the read waits for the filtered state to be drawn rather than a
    // fixed pause; the two branches are exclusive, so the absences below are judged on that drawn
    // state.
    $filtered = eventually(function () use ($page): array {
        $filtered = $page->script(
            '({'
            .'  filtered: !!document.querySelector(\'[data-slot="table-empty-filtered"]\'),'
            .'  authored: !!document.querySelector(\'[data-slot="table-empty-state"]\'),'
            .'  icon: !!document.querySelector(\'[data-slot="table-empty-icon"]\'),'
            .' })',
        );

        expect($filtered['filtered'])->toBeTrue();

        return $filtered;
    });

    expect($filtered['filtered'])->toBeTrue()
        // POSITIVE CONTROL for the split: the author's state and its icon are
        // NOT what a filtered-empty table draws, which is the whole reason the
        // two branches exist.
        ->and($filtered['authored'])->toBeFalse()
        ->and($filtered['icon'])->toBeFalse();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});
