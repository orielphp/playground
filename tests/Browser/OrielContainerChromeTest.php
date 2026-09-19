<?php

declare(strict_types=1);

/**
 * ADR-0086 in the browser: the container chrome, and the callout built on it.
 *
 * The first test here is the one this page exists for. The gap read discharged
 * Section's own falsifier by READING the accessible-name computation, and said
 * in the same breath that a reading is not a run — ADR-0081's lesson is that
 * axe cannot see a MISSING aria relationship, so a presence check is not the
 * check. This asserts the name a browser actually computes, with the icon on
 * the page rather than assumed.
 *
 * A node's `key()` is not a DOM attribute, so every container here is located
 * by its own heading. That is fragile if the page is reworded and the page is
 * ours, which is the trade taken rather than painting test-only attributes
 * onto a demo.
 */

/**
 * JS that resolves a container by the text of its heading. `$slot` is the
 * container's own slot name and `$titleSlot` its heading's, so the same
 * helper reaches a section's card and a callout's alert.
 */
function containerByHeading(string $slot, string $titleSlot, string $heading): string
{
    return "[...document.querySelectorAll('[data-slot=\"{$slot}\"]')]"
        // A status callout's heading starts with its visually hidden
        // announcement, which `innerText` includes, so this matches anywhere
        // in the heading rather than at its start.
        .".find((el) => (el.querySelector('[data-slot=\"{$titleSlot}\"]')?.innerText ?? '').includes(".json_encode($heading).'))';
}

function sectionByHeading(string $heading): string
{
    return containerByHeading('card', 'card-title', $heading);
}

function calloutByHeading(string $heading): string
{
    return containerByHeading('alert', 'alert-title', $heading);
}

/**
 * Wraps a JS body so it can call `name(el)` for the accessible name a browser
 * computes, as axe itself computes it.
 *
 * axe's virtual tree only exists between `setup()` and `teardown()`, and the
 * teardown is in a `finally` deliberately: a body that throws part-way (which
 * is what a failing mutation looks like) would otherwise leave axe set up, and
 * every later read in the same page session fails with "Axe is already setup"
 * instead of the assertion that actually broke.
 */
function withAccessibleNames(string $body): string
{
    return '(() => { window.axe.setup(document.documentElement);'
        .' const name = (el) => window.axe.commons.text.accessibleTextVirtual(window.axe.utils.getNodeFromTree(el)).trim();'
        ." try { {$body} } finally { window.axe.teardown(); } })()";
}

it('leaves the collapse trigger named by its heading alone when the header carries an icon', function () {
    $page = withoutMotion(visit('/oriel-container-chrome')->inLightMode());

    $section = sectionByHeading('Delivery');

    $read = $page->script(withAccessibleNames(
        "const card = {$section};"
        .' const header = card.querySelector(\'[data-slot="card-header"]\');'
        .' const trigger = header.querySelector(\'[data-slot="card-title"] button\');'
        .' const action = header.querySelector(\'[data-oriel-section-after-header] a, [data-oriel-section-after-header] button\');'
        .' return { iconsInHeader: header.querySelectorAll("svg").length,'
        .'   iconsInTrigger: trigger.querySelectorAll("svg").length,'
        .'   triggerName: name(trigger),'
        .'   actionName: name(action) };'
    ));

    // The control FIRST: the icon really is in that header, so the assertion
    // below is about an icon that exists rather than one that never rendered.
    expect($read['iconsInHeader'])->toBe(2)   // the chrome icon plus the chevron
        ->and($read['iconsInTrigger'])->toBe(1); // the chevron only

    expect($read['triggerName'])->toBe('Delivery');

    // The computation is live rather than vacuous: the sibling button in the
    // same header computes its own, different name.
    expect($read['actionName'])->toBe('Reschedule');

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('rules a divider across the whole width of a divided section', function () {
    $page = withoutMotion(visit('/oriel-container-chrome')->inLightMode());

    // Geometry rather than a class count: a divider that stops at a grid gap
    // passes every class assertion and looks wrong (the geometry lesson).
    $widths = $page->script(
        '(() => {'
        .' const content = '.sectionByHeading('Recent activity').'.querySelector(\'[data-slot="card-content"] > div\');'
        .' const items = [...content.children];'
        .' return { content: Math.round(content.getBoundingClientRect().width),'
        .'   item: Math.round(items[1].getBoundingClientRect().width),'
        .'   rule: getComputedStyle(items[1]).borderBottomWidth,'
        .'   lastRule: getComputedStyle(items[items.length - 1]).borderBottomWidth,'
        .'   gap: getComputedStyle(content).rowGap }; })()'
    );

    expect($widths['item'])->toBe($widths['content'])
        ->and($widths['rule'])->not->toBe('0px')
        // The last item carries none, so the rules sit BETWEEN the items
        // rather than boxing the group.
        ->and($widths['lastRule'])->toBe('0px')
        ->and($widths['gap'])->toBe('0px');
});

it('draws no surface at all for an uncontained section, and keeps one for the callout inside it', function () {
    $page = withoutMotion(visit('/oriel-container-chrome')->inLightMode());

    $surfaces = $page->script(
        '(() => {'
        .' const read = (card) => { const s = getComputedStyle(card);'
        .'   const header = card.querySelector(\'[data-slot="card-header"]\');'
        .'   return { background: s.backgroundColor, radius: s.borderTopLeftRadius,'
        .'     headerPadding: header ? getComputedStyle(header).paddingLeft : null }; };'
        .' return { uncontained: read('.sectionByHeading('No surface of its own').'),'
        .'   contained: read('.sectionByHeading('Recent activity').'),'
        .'   callout: read('.calloutByHeading('Still a callout').') }; })()'
    );

    // Resolved geometry rather than presence (rule 3c): the surface goes, the
    // rounding goes with it, and the inline padding that held the content off
    // that surface goes too, so an uncontained heading lines up with the page.
    expect($surfaces['uncontained']['background'])->toBe('rgba(0, 0, 0, 0)')
        ->and($surfaces['uncontained']['radius'])->toBe('0px')
        ->and($surfaces['uncontained']['headerPadding'])->toBe('0px')
        // The control: a contained sibling on the same page paints all three, so
        // the absences above are `contained(false)` rather than a page that
        // draws no surfaces at all.
        ->and($surfaces['contained']['background'])->not->toBe('rgba(0, 0, 0, 0)')
        ->and($surfaces['contained']['radius'])->not->toBe('0px')
        ->and($surfaces['contained']['headerPadding'])->not->toBe('0px')
        // And a callout keeps its own surface inside an uncontained section.
        ->and($surfaces['callout']['background'])->not->toBe('rgba(0, 0, 0, 0)');
});

it('announces a callout status to a screen reader and to nobody else', function () {
    $page = withoutMotion(visit('/oriel-container-chrome')->inLightMode());

    // The heading's accessible name carries the status, and the element
    // carrying it paints nothing. Both halves are asserted, because either
    // alone is satisfied by a callout that simply prints "Warning" on the page
    // — and `innerText` is no use for the second half, since it reports
    // clipped text as text.
    $warning = $page->script(withAccessibleNames(
        'const el = '.calloutByHeading('Check the delivery window').'.querySelector(\'[data-slot="alert-title"]\');'
        .' const hidden = el.querySelector(".sr-only");'
        .' const box = hidden ? hidden.getBoundingClientRect() : null;'
        .' return { name: name(el),'
        .'   announced: hidden !== null,'
        .'   hiddenWidth: box ? Math.round(box.width) : null, hiddenHeight: box ? Math.round(box.height) : null,'
        .'   headingWidth: Math.round(el.getBoundingClientRect().width) };'
    ));

    expect($warning['announced'])->toBeTrue()
        ->and($warning['name'])->toBe('Warning Check the delivery window')
        // The announcement occupies a 1px box: it is read and never painted.
        ->and($warning['hiddenWidth'])->toBeLessThanOrEqual(1)
        ->and($warning['hiddenHeight'])->toBeLessThanOrEqual(1)
        // The control: the heading around it is a real, laid-out box, so the
        // measurement above is about the span rather than an unrendered tree.
        ->and($warning['headingWidth'])->toBeGreaterThan(100);

    // A callout is page content, not a live region: `role="alert"` would make
    // every one of these announce itself on arrival.
    $roles = $page->script(
        '[...document.querySelectorAll(\'[data-slot="alert"]\')].map((el) => el.getAttribute("role"))'
    );

    expect(array_unique((array) $roles))->toBe(['note']);
});

it('renders a status outside the four with no colour, icon or announcement', function () {
    $page = withoutMotion(visit('/oriel-container-chrome')->inLightMode());

    $custom = $page->script(
        '(() => {'
        .' const el = '.calloutByHeading('An unrecognised status still renders').';'
        .' const known = '.calloutByHeading('Check the delivery window').';'
        .' return { background: getComputedStyle(el).backgroundColor,'
        .'   knownBackground: getComputedStyle(known).backgroundColor,'
        .'   icons: el.querySelectorAll("svg").length,'
        .'   knownIcons: known.querySelectorAll("svg").length,'
        .'   srOnly: el.querySelectorAll(".sr-only").length }; })()'
    );

    // It still renders, and it is visibly the plain surface beside a status
    // that is not — which is the control on every negative here.
    expect($custom['icons'])->toBe(0)
        ->and($custom['srOnly'])->toBe(0)
        ->and($custom['knownIcons'])->toBe(1)
        ->and($custom['background'])->not->toBe($custom['knownBackground']);

    $page->assertSee('An unrecognised status still renders');
});

/**
 * Filament's `footerActions()` plus `footerActionsAlignment()` is a `Flex`
 * around the actions here, and this is the assertion that composition owes.
 * It shipped WRONG in this record's first draft — the `grow(false)` was
 * missing, so the lone action filled the row and `align('end')` had no free
 * space to move it through. Every unit suite, fixture and browser assertion
 * stayed green, because the WIRE was right and the LAYOUT was not. Nothing
 * short of resolved geometry catches that.
 */
it('aligns an action in a footer region, in both the section and the callout', function () {
    $page = withoutMotion(visit('/oriel-container-chrome')->inLightMode());

    $edges = $page->script(
        '(() => {'
        .' const read = (sel) => { const region = document.querySelector(sel);'
        .'   const button = region.querySelector("a, button");'
        .'   const style = getComputedStyle(region);'
        .'   return { regionRight: Math.round(region.getBoundingClientRect().right),'
        .'     regionPadding: Math.round(parseFloat(style.paddingRight)),'
        .'     buttonRight: Math.round(button.getBoundingClientRect().right),'
        .'     buttonLeft: Math.round(button.getBoundingClientRect().left),'
        .'     regionLeft: Math.round(region.getBoundingClientRect().left) }; };'
        .' return { section: read("[data-oriel-section-footer]"),'
        .'   callout: read("[data-oriel-callout-footer]") }; })()'
    );

    foreach (['section', 'callout'] as $region) {
        $read = $edges[$region];

        // The action sits at the region's inner right edge, and is NOT at its
        // left edge — the second half is the control, because a stretched
        // button touches both and would satisfy the first on its own.
        expect($read['buttonRight'])->toBe($read['regionRight'] - $read['regionPadding'], "{$region} footer action is not flush right")
            ->and($read['buttonLeft'])->toBeGreaterThan($read['regionLeft'] + 100, "{$region} footer action is stretched rather than aligned");
    }
});

/**
 * The primes invert the icon rule every other surface here follows, and the
 * inversion is the assertion: an icon beside words is decorative and hidden,
 * a BARE icon is the only content there is and has to be named. Both are on
 * the page, so neither half passes on the other's behalf.
 */
it('names a labelled icon prime and hides an unlabelled one', function () {
    $page = withoutMotion(visit('/oriel-container-chrome')->inLightMode());

    $icons = $page->script(withAccessibleNames(
        'const section = '.sectionByHeading('The stateless primes').';'
        .' const svgs = [...section.querySelectorAll("[data-slot=card-content] svg")];'
        .' return svgs.slice(0, 2).map((el) => ({ role: el.getAttribute("role"),'
        .'   hidden: el.getAttribute("aria-hidden"), name: name(el) }));'
    ));

    expect($icons[0]['role'])->toBe('img')
        ->and($icons[0]['name'])->toBe('Paid')
        ->and($icons[0]['hidden'])->toBeNull()
        // The control beside it: the same node without a label is decorative,
        // so a reader hears nothing rather than hearing an icon name.
        ->and($icons[1]['role'])->toBeNull()
        ->and($icons[1]['hidden'])->toBe('true')
        ->and($icons[1]['name'])->toBe('');

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('renders a real list, so its length and position are announced', function () {
    $page = withoutMotion(visit('/oriel-container-chrome')->inLightMode());

    $list = $page->script(
        '(() => { const ul = document.querySelector("[data-oriel-unordered-list]");'
        .' const first = ul.querySelector("li");'
        .' return { tag: ul.tagName, items: ul.querySelectorAll(":scope > li").length,'
        .'   listStyle: getComputedStyle(first).listStyleType,'
        .'   copyIsButton: ul.querySelector("button") !== null }; })()'
    );

    expect($list['tag'])->toBe('UL')
        ->and($list['items'])->toBe(4)
        ->and($list['listStyle'])->toBe('disc')
        // A copyable text inside is a real button, so it is keyboard reachable.
        ->and($list['copyIsButton'])->toBeTrue();
});

it('flows list items down each column rather than across the rows', function () {
    $page = withoutMotion(visit('/oriel-container-chrome')->inLightMode());

    // v5 lays this list out with CSS multi-column, which is column-MAJOR:
    // items one and two sit above each other in the first column. A grid
    // would put them side by side, and every class assertion would still pass
    // (the geometry lesson), so this is measured from the painted boxes.
    $items = $page->script(
        '(() => [...document.querySelector("[data-oriel-unordered-list]").children]'
        .'.map((li) => { const b = li.getBoundingClientRect();'
        .'   return { left: Math.round(b.left), top: Math.round(b.top) }; }))()'
    );

    expect($items)->toHaveCount(4);

    // First two share a column and differ in row.
    expect($items[1]['left'])->toBe($items[0]['left'])
        ->and($items[1]['top'])->toBeGreaterThan($items[0]['top']);

    // The third starts the next column, level with the first.
    expect($items[2]['left'])->toBeGreaterThan($items[0]['left'])
        ->and($items[2]['top'])->toBe($items[0]['top']);
});

it('lays a compact empty state on its side rather than tightening it', function () {
    $page = withoutMotion(visit('/oriel-container-chrome')->inLightMode());

    // Resolved geometry (rule 3c): compact is a different LAYOUT here, so the
    // icon moves BESIDE the heading instead of above it. Comparing the two
    // empty states on one page is what makes that measurable.
    $boxes = $page->script(
        '(() => { const read = (el) => {'
        .'   const icon = el.querySelector("[data-oriel-empty-state-icon]");'
        .'   const heading = el.querySelector("h2");'
        .'   const i = icon.getBoundingClientRect(); const h = heading.getBoundingClientRect();'
        .'   return { iconBottom: Math.round(i.bottom), headingTop: Math.round(h.top),'
        .'     iconRight: Math.round(i.right), headingLeft: Math.round(h.left) }; };'
        .' const states = [...document.querySelectorAll("[data-oriel-empty-state]")];'
        .' return { full: read(states[0]), compact: read(states[1]) }; })()'
    );

    // Stacked: the icon finishes above the heading starts.
    expect($boxes['full']['iconBottom'])->toBeLessThanOrEqual($boxes['full']['headingTop']);
    // Beside: the icon ends to the LEFT of the heading, and they overlap
    // vertically rather than stacking.
    expect($boxes['compact']['iconRight'])->toBeLessThanOrEqual($boxes['compact']['headingLeft'])
        ->and($boxes['compact']['iconBottom'])->toBeGreaterThan($boxes['compact']['headingTop']);
});

it('passes accessibility in dark mode', function () {
    withoutMotion(visit('/oriel-container-chrome')->inDarkMode())
        ->assertSee('Callout statuses')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
