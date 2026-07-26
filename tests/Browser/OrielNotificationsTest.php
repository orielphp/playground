<?php

use App\Models\User;
use App\Support\DemoNotifiable;
use Oriel\Oriel\Notifications\Notification;

// ADR-0035 N5 as built: the database-notifications reader driven for real. The
// reader is composed entirely from shipped builders, so what these prove is the
// composition, not new chrome: unread rows read as unread, the bulk action and
// the toolbar action move read state, the count in the app's own nav badge
// follows, and the ternary filter cycles.

const UNREAD_BADGE = '[data-testid="unread-badge"]';
const NOTIFICATION_ROWS = '[data-slot="table-body"] tr';
const NOTIFICATION_SELECT_PAGE = '[data-slot="table-select-page"]';
const NOTIFICATION_FIRST_ROW_CHECKBOX = '[data-slot="table-body"] tr:first-child [data-slot="table-select-row"]';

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
