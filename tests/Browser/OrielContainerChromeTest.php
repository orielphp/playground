<?php

declare(strict_types=1);

/**
 * axe cannot see a missing aria relationship, so for the first test a presence check is not the
 * check: it asserts the name a browser actually computes, with the icon on the page rather than
 * assumed.
 *
 * A node's `key()` is not a DOM attribute, so every container here is located by its own
 * heading. That is fragile if the page is reworded and the page is ours, which is the trade
 * taken rather than painting test-only attributes onto a demo.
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

it('rules a divider across the whole width of a divided section', function () {
    $page = withoutMotion(visit('/oriel-container-chrome')->inLightMode());

    // Geometry rather than a class count: a divider that stops at a grid gap passes every class
    // assertion and looks wrong.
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

    // Resolved geometry rather than presence: the surface goes, the rounding goes with it, and the
    // inline padding that held the content off that surface goes too, so an uncontained heading
    // lines up with the page.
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

/**
 * Filament's `footerActions()` plus `footerActionsAlignment()` is a `Flex` around the actions here,
 * and this is the assertion that composition owes. Without `grow(false)` the lone action fills the
 * row and `alignment('end')` has no free space to move it through, while every unit suite, fixture
 * and browser presence assertion stays green, because the wire is right and the layout is not.
 * Nothing short of resolved geometry catches that.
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

        // The action sits at the region's inner right edge, and is not at its left edge. The
        // second half is the control, because a stretched button touches both and would satisfy
        // the first on its own.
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

    $icons = withAxe($page)->script(withAccessibleNames(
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

    // v5 lays this list out with CSS multi-column, which is column-major: items one and two sit
    // above each other in the first column. A grid would put them side by side, and every class
    // assertion would still pass, so this is measured from the painted boxes.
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

    // Resolved geometry: compact is a different layout here, so the icon moves beside the heading
    // instead of above it. Comparing the two empty states on one page is what makes that
    // measurable.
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

it('paints a status callout icon in the status colour rather than the foreground', function () {
    $page = withoutMotion(visit('/oriel-container-chrome')->inLightMode());

    // The vendored alert colours a direct svg child `text-current` at (0,1,1), which beat the
    // icon's own colour class: the observed defect was a black icon on an amber callout. The
    // expected colour is resolved from --warning-text (not the amber surface token) through a probe, so the comparison is
    // colour against colour in whatever syntax the browser serialises.
    $colours = $page->script(
        '(() => { const probe = document.createElement("span"); probe.style.color = "var(--warning-text)";'
        .' document.body.appendChild(probe); const warning = getComputedStyle(probe).color; probe.remove();'
        .' const alert = '.calloutByHeading('Check the delivery window').';'
        .' return { icon: getComputedStyle(alert.querySelector(":scope > svg")).color, warning,'
        .'   foreground: getComputedStyle(alert).color }; })()'
    );

    expect($colours['icon'])->toBe($colours['warning'])
        // The control: the two colours differ, so equality above is not a page where the token
        // and the foreground happen to coincide.
        ->and($colours['warning'])->not->toBe($colours['foreground']);
});

/**
 * An explicit `primary` on text or a bare icon draws the primary token and an unset colour inherits
 * (ADR-0010 amendment 2026-12-10). The playground's own primary is a near-neutral that equals the
 * foreground in dark mode, so the token is set to a distinct colour on the root first: otherwise
 * "primary" and "inherited" could not be told apart, and the test would pass on a renderer that
 * drew nothing. The colours are compared as the browser computes them.
 */
it('draws an explicit primary in the primary token and an unset colour in the surrounding colour', function (string $mode) {
    $visit = visit('/oriel-container-chrome');
    $page = withoutMotion($mode === 'dark' ? $visit->inDarkMode() : $visit->inLightMode());

    $colours = $page->script(
        '(() => { document.documentElement.style.setProperty("--primary", "rgb(5, 150, 105)");'
        .' const probe = document.createElement("span"); probe.style.color = "var(--primary)";'
        .' document.body.appendChild(probe); const token = getComputedStyle(probe).color; probe.remove();'
        .' const item = (text) => [...document.querySelectorAll("span")].find((el) => el.textContent.trim() === text);'
        .' const primary = item("Quoted in the primary colour"); const unset = item("Ships on Tuesday");'
        .' return { token, primary: getComputedStyle(primary).color, unset: getComputedStyle(unset).color,'
        .'   surrounding: getComputedStyle(unset.closest("li")).color,'
        .'   icon: getComputedStyle(document.querySelector("svg[aria-label=\"Primary\"]")).color }; })()'
    );

    expect($colours['primary'])->toBe($colours['token'])
        ->and($colours['icon'])->toBe($colours['token'])
        ->and($colours['unset'])->toBe($colours['surrounding'])
        // The control: the token differs from the surrounding colour in both modes.
        ->and($colours['token'])->not->toBe($colours['surrounding']);
})->with(['light', 'dark']);

/**
 * The after-header region wraps under the title block when the row cannot hold both (v5's
 * `flex-wrap` header content), and sits at the right of it when it can. Geometry at both widths,
 * since a squeezed title and a wrapped region pass every presence assertion.
 */
it('wraps a section\'s after-header region below its title on a phone and keeps it beside the title on desktop', function () {
    $page = withoutMotion(visit('/oriel-container-chrome')->inLightMode());

    $read = 'JSON.parse(JSON.stringify((() => {'
        .' const card = '.sectionByHeading('Reporting period').';'
        .' const text = card.querySelector("[data-slot=card-title]").parentElement.getBoundingClientRect();'
        .' const after = card.querySelector("[data-oriel-section-after-header]").getBoundingClientRect();'
        .' const header = card.querySelector("[data-slot=card-header]").getBoundingClientRect();'
        .' return { textTop: text.top, textBottom: text.bottom, textWidth: text.width, afterTop: after.top, afterLeft: after.left,'
        .'   afterRight: after.right, headerRight: header.right, headerLeft: header.left }; })()))';

    resizeAndSettle($page, 1280);
    $wide = $page->script($read);

    // Beside the title, flush to the header's inner right edge (the card's 16px inline padding).
    expect($wide['afterTop'])->toBeLessThan($wide['textBottom'])
        ->and(round($wide['headerRight'] - $wide['afterRight']))->toBe(16.0)
        ->and($wide['textWidth'])->toBeGreaterThan(400);

    resizeAndSettle($page, 390);
    $phone = $page->script($read);

    // Below the title block, and the title keeps the header's whole width rather than what is left.
    expect($phone['afterTop'])->toBeGreaterThanOrEqual($phone['textBottom'])
        ->and($phone['afterLeft'])->toBeLessThan($phone['textWidth'] + $phone['headerLeft'])
        ->and($phone['textWidth'])->toBeGreaterThan(300);

    $page->assertNoJavaScriptErrors();
});
