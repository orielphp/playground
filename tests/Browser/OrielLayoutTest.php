<?php

declare(strict_types=1);

// ADR-0009 layer 4 for the ADR-0028 layout wave. Covers the profile grid's
// computed column count at a desktop and a narrow viewport (the elected L6
// verification approach: the browser layer asserts real resolved tracks, so a
// class-table typo or a Tailwind generation break reds here), the full-width
// fieldset span, and the users page's collapsible section: toggle, aria, the
// client-only state surviving a table sort's partial reload, and axe over the
// collapsed AND expanded settled states in both color modes.

const SECTION_TRIGGER = '[data-slot="card-title"] h2 button';

it('renders the profile grid two columns wide at desktop width', function () {
    $page = visit('/oriel-profile')->resize(1280, 900);

    $tracks = $page->script(
        "getComputedStyle(document.querySelector('[data-oriel-tab-panel=\"dates\"] .grid')).gridTemplateColumns.split(' ').length"
    );

    expect($tracks)->toBe(2);
});

it('stacks the profile grid at a narrow width', function () {
    $page = visit('/oriel-profile')->resize(390, 844);

    $tracks = $page->script(
        "getComputedStyle(document.querySelector('[data-oriel-tab-panel=\"dates\"] .grid')).gridTemplateColumns.split(' ').length"
    );

    expect($tracks)->toBe(1);
});

it('spans a full-width field across the whole grid', function () {
    // The profile's fieldset moved into a Tab when ADR-0032 regrouped the form,
    // so the full-span assertion now rides the skills field inside the Expertise
    // tab, which stays mounted (unmountOnHide is off) and so has resolved styles
    // even while another tab is active.
    $page = visit('/oriel-profile')->resize(1280, 900);

    $gridColumn = $page->script(
        "getComputedStyle(document.querySelector('[data-oriel-tab-panel=\"expertise\"] .grid > div')).gridColumn"
    );

    expect($gridColumn)->toContain('1 / -1');
});

it('toggles the users about-section and keeps its state across a table sort', function () {
    seedThreeBrowserUsers();

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    // Collapsed from the wire flag: trigger present, content hidden.
    $page->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'false')
        ->assertDontSee('all driven by the wire envelope')
        ->click(SECTION_TRIGGER)
        ->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'true')
        ->assertSee('all driven by the wire envelope')
        // A sort is an Inertia partial reload on this same page (no visit);
        // the client-only open state must survive the envelope swap.
        ->click('Name')
        ->assertQueryStringHas('sort', 'name')
        ->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'true')
        ->assertSee('all driven by the wire envelope')
        // And it closes again.
        ->click(SECTION_TRIGGER)
        ->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'false')
        ->assertDontSee('all driven by the wire envelope')
        ->assertNoJavaScriptErrors();
});

it('passes accessibility with the section collapsed and expanded in light mode', function () {
    seedThreeBrowserUsers();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->assertNoAccessibilityIssues() // collapsed settled state
        ->click(SECTION_TRIGGER)
        ->assertSee('all driven by the wire envelope')
        ->assertNoAccessibilityIssues() // expanded settled state
        ->assertNoJavaScriptErrors();
});

it('passes accessibility with the section collapsed and expanded in dark mode', function () {
    seedThreeBrowserUsers();

    withoutMotion(visit('/oriel-users')->inDarkMode())
        ->assertNoAccessibilityIssues()
        ->click(SECTION_TRIGGER)
        ->assertSee('all driven by the wire envelope')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders the profile layout dark without regressions', function () {
    withoutMotion(visit('/oriel-profile')->inDarkMode())
        ->assertSee('Your profile')
        ->assertSee('Dates')
        ->assertSee('Preferences')
        ->assertSee('Expertise')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

/*
 * ADR-0032. The centrepiece is the hidden-tab error contract (T2): an invalid
 * submit whose only failure sits in a tab the user is not looking at must
 * activate that tab, mark its trigger, and show the field's error. Alongside it:
 * tab keyboard navigation per the APG pattern, the URL and localStorage
 * persistence surfaces, the flex row's reflow, and the reordered grid.
 */

const TAB_EXPERTISE = '[data-oriel-tab-trigger="expertise"]';

const TAB_DATES = '[data-oriel-tab-trigger="dates"]';

const OVERLONG_SKILL = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

it('activates and marks the erroring tab on an invalid submit (ADR-0032 T2)', function () {
    $page = withoutMotion(visit('/oriel-profile')->inLightMode());

    // The failure is planted in Expertise, the third tab, while Dates is active.
    $page->assertAttribute(TAB_DATES, 'aria-selected', 'true')
        ->click(TAB_EXPERTISE)
        ->fill('[placeholder="Add a skill and press Enter"]', OVERLONG_SKILL)
        ->keys('[placeholder="Add a skill and press Enter"]', ['Enter'])
        ->keys('[placeholder="Add a skill and press Enter"]', ['Escape'])
        ->click(TAB_DATES)
        ->assertAttribute(TAB_DATES, 'aria-selected', 'true')
        // A valid birthday, so skills is the only thing wrong.
        ->fill('input[type="date"]', '1990-05-01')
        ->submit()
        // The contract, in three parts.
        ->assertAttribute(TAB_EXPERTISE, 'aria-selected', 'true')
        ->assertVisible(TAB_EXPERTISE.' [data-oriel-tab-error]')
        ->assertSee('30 characters')
        ->assertNoJavaScriptErrors();
});

it('conveys the tab error as text, not colour alone, and stays accessible', function () {
    $page = withoutMotion(visit('/oriel-profile')->inLightMode());

    $page->click(TAB_EXPERTISE)
        ->fill('[placeholder="Add a skill and press Enter"]', OVERLONG_SKILL)
        ->keys('[placeholder="Add a skill and press Enter"]', ['Enter'])
        ->keys('[placeholder="Add a skill and press Enter"]', ['Escape'])
        // The date input sits in the Dates panel, which is present but hidden
        // while Expertise is active, so switch back before filling it.
        ->click(TAB_DATES)
        ->fill('input[type="date"]', '1990-05-01')
        ->submit()
        ->assertVisible(TAB_EXPERTISE.' [data-oriel-tab-error]');

    // WCAG 1.4.1: the marker is not colour alone. aria-describedby points at
    // sr-only text, because ARIA 1.2 deprecates aria-invalid on role="tab".
    $described = $page->script(
        "(() => { const t = document.querySelector('[data-oriel-tab-trigger=\"expertise\"]');"
        .' const id = t.getAttribute("aria-describedby");'
        .' return id ? document.getElementById(id)?.textContent?.trim() : null; })()'
    );

    expect($described)->toBe('Contains errors');

    // The marked-error state is its own settled axe target.
    $page->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('leaves a manual tab switch alone after a failed submit', function () {
    $page = withoutMotion(visit('/oriel-profile')->inLightMode());

    $page->click(TAB_EXPERTISE)
        ->fill('[placeholder="Add a skill and press Enter"]', OVERLONG_SKILL)
        ->keys('[placeholder="Add a skill and press Enter"]', ['Enter'])
        ->keys('[placeholder="Add a skill and press Enter"]', ['Escape'])
        // The date input sits in the hidden Dates panel; switch back to fill it.
        ->click(TAB_DATES)
        ->fill('input[type="date"]', '1990-05-01')
        ->submit()
        ->assertAttribute(TAB_EXPERTISE, 'aria-selected', 'true')
        // The user deliberately looks elsewhere. The mark stays; the activation
        // does not fight them, because revealing fires on a CHANGE of the
        // failing set, not on every render.
        ->click(TAB_DATES)
        ->assertAttribute(TAB_DATES, 'aria-selected', 'true')
        ->assertAttribute(TAB_EXPERTISE, 'aria-selected', 'false')
        ->assertVisible(TAB_EXPERTISE.' [data-oriel-tab-error]')
        ->assertNoJavaScriptErrors();
});

it('reproduces the active tab from the URL and writes it without a history entry', function () {
    $page = withoutMotion(visit('/oriel-profile'));

    $page->click(TAB_EXPERTISE)
        ->assertQueryStringHas('tab', 'expertise');

    // A direct visit to the parameter opens that tab (T3).
    withoutMotion(visit('/oriel-profile?tab=preferences'))
        ->assertAttribute('[data-oriel-tab-trigger="preferences"]', 'aria-selected', 'true')
        ->assertNoJavaScriptErrors();
});

it('navigates the tab list with the arrow keys per the APG pattern', function () {
    $page = withoutMotion(visit('/oriel-profile'));

    $page->keys(TAB_DATES, ['ArrowRight'])
        ->assertAttribute('[data-oriel-tab-trigger="preferences"]', 'aria-selected', 'true')
        ->keys('[data-oriel-tab-trigger="preferences"]', ['ArrowRight'])
        ->assertAttribute(TAB_EXPERTISE, 'aria-selected', 'true')
        // The APG requires wrapping: past the last tab, focus returns to the
        // first. reka's TabsList defaults loop to true, so this is its own
        // behaviour rather than something Oriel configures.
        ->keys(TAB_EXPERTISE, ['ArrowRight'])
        ->assertAttribute(TAB_DATES, 'aria-selected', 'true')
        ->assertNoJavaScriptErrors();
});

it('remembers a collapsed section across a full reload (ADR-0032 P1)', function () {
    seedThreeBrowserUsers();

    // refresh(), not a second visit(): the plugin gives every visit() a clean
    // storage context, which would wipe the very key this test exists to prove
    // survives a reload.
    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    // Declared collapsed, so opening it is the non-default state that persists.
    $page->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'false')
        ->click(SECTION_TRIGGER)
        ->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'true')
        ->refresh()
        ->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'true')
        ->assertSee('all driven by the wire envelope')
        // Returning it to the declared state clears the key, so the next reload
        // is back to the author's default rather than to a stored "open".
        ->click(SECTION_TRIGGER)
        ->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'false')
        ->refresh()
        ->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'false')
        ->assertNoJavaScriptErrors();
});

it('reflows the flex row from stacked to side by side across two widths', function () {
    $page = withoutMotion(visit('/oriel-profile')->resize(390, 844));

    $page->click('[data-oriel-tab-trigger="preferences"]');

    $narrow = $page->script(
        "getComputedStyle(document.querySelector('[data-oriel-tab-panel=\"preferences\"] [data-slot=\"flex\"]')).flexDirection"
    );

    expect($narrow)->toBe('column');

    $page->resize(1280, 900);

    $wide = $page->script(
        "getComputedStyle(document.querySelector('[data-oriel-tab-panel=\"preferences\"] [data-slot=\"flex\"]')).flexDirection"
    );

    expect($wide)->toBe('row');
});

it('renders the reordered date fields in an order that differs from the markup', function () {
    $page = withoutMotion(visit('/oriel-profile')->resize(1280, 900));

    // The reminder is first in the DOM, second on screen. Comparing DOM index
    // against painted position is the only assertion that proves order() works
    // rather than that the markup happened to be in that sequence.
    $positions = $page->script(
        "(() => { const items = [...document.querySelectorAll('[data-oriel-tab-panel=\"dates\"] .grid > div')];"
        .' return items.map((item) => ({'
        .' order: getComputedStyle(item).order,'
        .' left: Math.round(item.getBoundingClientRect().left) })); })()'
    );

    // Three fields as of ADR-0088, which added `deadline` at order 3. The
    // inversion this test exists for is reminder (DOM 0, order 2) against
    // birthday (DOM 2, order 1), and it is unchanged: birthday still paints
    // to the LEFT of the field declared before it.
    expect($positions[0]['order'])->toBe('2')
        ->and($positions[1]['order'])->toBe('3')
        ->and($positions[2]['order'])->toBe('1')
        ->and($positions[2]['left'])->toBeLessThan($positions[0]['left']);
});

it('passes accessibility over the tabbed profile in dark mode', function () {
    withoutMotion(visit('/oriel-profile')->inDarkMode())
        ->assertSee('Dates')
        ->assertNoAccessibilityIssues()
        ->click(TAB_EXPERTISE)
        ->assertSee('Skills')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

/*
 * Stabilisation of two ADR-0032 layout defects. Both passed presence checks and
 * axe while looking wrong, so every assertion below is on computed geometry:
 * what the box actually resolves to, not what is in the DOM.
 *
 * Tabs: `scrollable` makes the list a horizontal scroller, and CSS Overflow §3
 * promotes the untouched y axis to `auto` along with it, so the vendored
 * trigger's 1px underline overhang became a full-height scrollbar beside a list
 * that fits. Section: the vendored card hands its bottom padding to a footer
 * through a :has() presence selector, which a v-show footer satisfied while
 * collapsed and contributing no height.
 */

const TAB_LIST = '[data-slot="tabs-list"]';

/** Probe the tab list's two scroll axes by trying to move each one. */
function tabListScroll(): string
{
    return "(() => { const l = document.querySelector('".TAB_LIST."');"
        .' l.scrollTop = 999; const top = l.scrollTop; l.scrollTop = 0;'
        .' l.scrollLeft = 999; const left = l.scrollLeft; l.scrollLeft = 0;'
        .' return { scrollWidth: l.scrollWidth, clientWidth: l.clientWidth,'
        .' scrollHeight: l.scrollHeight, clientHeight: l.clientHeight,'
        .' topReached: top, leftReached: left,'
        .' scrollbarWidth: getComputedStyle(l).scrollbarWidth }; })()';
}

/** The section card's own vertical rhythm, in resolved pixels. */
function sectionBoxes(): string
{
    return '(() => { const card = document.querySelector(\'[data-slot="card"]\');'
        .' const cs = getComputedStyle(card); const rect = card.getBoundingClientRect();'
        .' const q = (slot) => card.querySelector(`:scope > [data-slot="${slot}"]`);'
        .' const header = q("card-header"), content = q("card-content"), footer = q("card-footer");'
        .' const box = (el) => el && getComputedStyle(el).display !== "none"'
        .' ? el.getBoundingClientRect() : null;'
        .' const h = box(header), c = box(content), f = box(footer);'
        .' return { paddingTop: parseFloat(cs.paddingTop), paddingBottom: parseFloat(cs.paddingBottom),'
        .' height: Math.round(rect.height),'
        .' lastVisibleToCardBottom: Math.round(rect.bottom - (f ?? c ?? h).bottom),'
        .' contentToCardBottom: c ? Math.round(rect.bottom - c.bottom) : null,'
        .' footerVisible: f !== null }; })()';
}

it('leaves the tab list unscrollable on its vertical axis when the tabs fit', function () {
    // The reported bug, measured: the list fits horizontally, yet the y axis
    // scrolls by the trigger underline's 1px, which is what paints a full-height
    // scrollbar down the side of a 32px strip.
    $page = withoutMotion(visit('/oriel-profile')->inLightMode())->resize(1280, 900);

    $scroll = $page->script(tabListScroll());

    // Nothing overflows on either axis, so no bar can be laid out on either.
    // The vertical pixel came from the vendored trigger's underline, and
    // scrollHeight is the measurement that catches it coming back.
    expect($scroll['scrollWidth'])->toBe($scroll['clientWidth'])
        ->and($scroll['scrollHeight'])->toBe($scroll['clientHeight'])
        ->and($scroll['topReached'])->toBe(0)
        ->and($scroll['leftReached'])->toBe(0);
});

it('still scrolls the tab list horizontally when it genuinely overflows', function () {
    // A narrow viewport rather than an extra-tabs fixture, so the honest case is
    // the shipped demo at a width a phone actually reaches.
    $page = withoutMotion(visit('/oriel-profile')->inLightMode())->resize(280, 844);

    $scroll = $page->script(tabListScroll());

    expect($scroll['scrollWidth'])->toBeGreaterThan($scroll['clientWidth'])
        ->and($scroll['leftReached'])->toBeGreaterThan(0)
        // The x axis scrolls; the y axis has nothing to scroll and could not
        // show a bar if it did, and the chrome stays off because a classic 15px
        // bar takes half of the h-8 strip and crushes the triggers with it.
        ->and($scroll['scrollHeight'])->toBe($scroll['clientHeight'])
        ->and($scroll['topReached'])->toBe(0)
        ->and($scroll['scrollbarWidth'])->toBe('none');
});

it('reaches every tab with the arrow keys while the list is overflowing', function () {
    // The ADR-0032 keyboard contract has to survive the scroll treatment: with
    // the chrome hidden, the arrow keys are the accessible way across, so the
    // last tab must both activate AND be scrolled inside the list's box.
    $page = withoutMotion(visit('/oriel-profile')->inLightMode())->resize(280, 844);

    $page->keys(TAB_DATES, ['ArrowRight'])
        ->assertAttribute('[data-oriel-tab-trigger="preferences"]', 'aria-selected', 'true')
        ->keys('[data-oriel-tab-trigger="preferences"]', ['ArrowRight'])
        ->assertAttribute(TAB_EXPERTISE, 'aria-selected', 'true');

    $visible = $page->script(
        "(() => { const l = document.querySelector('".TAB_LIST."');"
        ." const t = document.querySelector('".TAB_EXPERTISE."');"
        .' const lr = l.getBoundingClientRect(), tr = t.getBoundingClientRect();'
        .' return Math.round(tr.right) <= Math.round(lr.right) + 1'
        .' && Math.round(tr.left) >= Math.round(lr.left) - 1; })()'
    );

    expect($visible)->toBeTrue();

    $page->keys(TAB_EXPERTISE, ['ArrowRight'])
        ->assertAttribute(TAB_DATES, 'aria-selected', 'true')
        ->assertNoJavaScriptErrors();
});

it('pads the collapsed section symmetrically even though it carries a footer', function () {
    seedThreeBrowserUsers();

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    // Collapsed: the card is a tight header-only box with matching padding top
    // and bottom, and no footer band contributing to it.
    $collapsed = $page->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'false')
        ->script(sectionBoxes());

    expect($collapsed['paddingBottom'])->toBe($collapsed['paddingTop'])
        ->and($collapsed['paddingBottom'])->toBeGreaterThan(0)
        ->and($collapsed['lastVisibleToCardBottom'])->toBe($collapsed['paddingBottom'])
        ->and($collapsed['footerVisible'])->toBeFalse();

    // Expanded: the footer band takes the bottom edge and keeps its own rhythm,
    // so the card hands its bottom padding over rather than doubling up.
    $expanded = $page->click(SECTION_TRIGGER)
        ->assertSee('all driven by the wire envelope')
        ->script(sectionBoxes());

    expect($expanded['footerVisible'])->toBeTrue()
        ->and($expanded['paddingBottom'])->toBe(0)
        ->and($expanded['lastVisibleToCardBottom'])->toBe(0)
        ->and($expanded['contentToCardBottom'])->toBeGreaterThan(0)
        ->and($expanded['height'])->toBeGreaterThan($collapsed['height']);

    $page->assertNoJavaScriptErrors();
});

it('pads the collapsed section symmetrically with a footer in dark mode', function () {
    seedThreeBrowserUsers();

    $page = withoutMotion(visit('/oriel-users')->inDarkMode());

    $collapsed = $page->script(sectionBoxes());

    expect($collapsed['paddingBottom'])->toBe($collapsed['paddingTop'])
        ->and($collapsed['lastVisibleToCardBottom'])->toBe($collapsed['paddingBottom']);

    $expanded = $page->click(SECTION_TRIGGER)
        ->assertSee('all driven by the wire envelope')
        ->script(sectionBoxes());

    expect($expanded['footerVisible'])->toBeTrue()
        ->and($expanded['lastVisibleToCardBottom'])->toBe(0);

    $page->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('pads a footerless collapsible section the same way in both modes', function (string $mode) {
    // The control: the check page's section has no footer and no aside, so its
    // padding is what the footer-bearing one is measured against. The fix must
    // not move it.
    $page = withoutMotion($mode === 'dark'
        ? visit('/oriel-check')->inDarkMode()
        : visit('/oriel-check')->inLightMode());

    $expanded = $page->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'true')
        ->script(sectionBoxes());

    expect($expanded['paddingBottom'])->toBe($expanded['paddingTop'])
        ->and($expanded['paddingBottom'])->toBeGreaterThan(0)
        ->and($expanded['contentToCardBottom'])->toBe($expanded['paddingBottom'])
        ->and($expanded['footerVisible'])->toBeFalse();

    $collapsed = $page->click(SECTION_TRIGGER)
        ->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'false')
        ->script(sectionBoxes());

    expect($collapsed['paddingBottom'])->toBe($expanded['paddingBottom'])
        ->and($collapsed['lastVisibleToCardBottom'])->toBe($collapsed['paddingBottom'])
        ->and($collapsed['height'])->toBeLessThan($expanded['height']);

    $page->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
})->with(['light', 'dark']);
