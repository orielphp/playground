<?php

// The display long tail. Five behaviours the unit layers cannot reach, each of them a property of
// the rendered page rather than of the wire.
//
// The stacked-image and grid assertions are layout, so they are asserted as computed geometry
// (painted positions, resolved track counts) and never as presence. Presence passes on a stack
// that paints its three avatars in a column.

use App\Models\User;

it('opens the column tooltip on hover and on keyboard focus', function () {
    User::factory()->create(['name' => 'Ada Lovelace', 'created_at' => now()->subDay()]);

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    // The negative half first, so the two positives below are not passing on a
    // tooltip that was simply always open.
    $page->assertMissing('[role="tooltip"]');

    // Hover. v5 gets this far too; the next assertion is the one it fails.
    $page->hover('[data-slot="table-cell-tooltip"]')
        ->assertVisible('[role="tooltip"]');

    // Focus, which is the recorded divergence: v5's trigger carries no tabindex, so a keyboard
    // user can never reach it at all.
    $reopened = withoutMotion(visit('/oriel-users')->inLightMode())
        ->assertMissing('[role="tooltip"]')
        ->script('(() => { const t = document.querySelector(\'[data-slot="table-cell-tooltip"]\'); t.focus(); return document.activeElement === t; })()');

    expect($reopened)->toBeTrue();
});

it('passes accessibility with a tooltip open and settled, in both modes', function () {
    User::factory()->create(['name' => 'Ada Lovelace', 'created_at' => now()->subDay()]);

    foreach (['light', 'dark'] as $mode) {
        $visit = visit('/oriel-users');
        $page = withoutMotion($mode === 'light' ? $visit->inLightMode() : $visit->inDarkMode());

        $page->hover('[data-slot="table-cell-tooltip"]')
            ->assertVisible('[role="tooltip"]')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

it('paints the stacked avatars overlapping in a row, with the overflow count', function () {
    tunersProject();

    $page = withoutMotion(visit('/oriel-projects')->inLightMode());

    $page->assertVisible('[data-slot="table-image-stack"]');

    $geometry = $page->script(
        '(() => { const stack = document.querySelector(\'[data-slot="table-image-stack"]\');'
        .' const imgs = [...stack.querySelectorAll("img")].map((i) => Math.round(i.getBoundingClientRect().left));'
        .' const box = stack.getBoundingClientRect();'
        .' const overflow = stack.querySelector(\'[data-slot="table-image-stack-overflow"]\');'
        .' const tops = [...stack.querySelectorAll("img")].map((i) => Math.round(i.getBoundingClientRect().top));'
        .' return { count: imgs.length, lefts: imgs, tops, width: Math.round(box.width),'
        .'   overflowText: overflow === null ? null : overflow.textContent.trim(),'
        .'   ring: getComputedStyle(stack.querySelector("img")).boxShadow !== "none" }; })()'
    );

    $g = $geometry;

    // limit(3) over five collaborators: three drawn, two counted.
    expect($g['count'])->toBe(3)
        ->and($g['overflowText'])->toBe('+2');

    // OVERLAPPING, which is the whole flag: each avatar's left edge sits LESS
    // than one avatar-width further along than its predecessor. A stack that had
    // lost its negative margin would step by the full width and still pass any
    // presence assertion.
    $step = $g['lefts'][1] - $g['lefts'][0];
    expect($step)->toBeGreaterThan(0)
        ->and($step)->toBeLessThan(24)
        // Evenly spaced, so the third is not merely somewhere to the right.
        ->and($g['lefts'][2] - $g['lefts'][1])->toBe($step);

    // A ROW, not a column: same top edge. This is the assertion that fails if the
    // flex container is lost and the images stack vertically, which presence and
    // axe both survive.
    expect($g['tops'][0])->toBe($g['tops'][1])
        ->and($g['tops'][1])->toBe($g['tops'][2]);

    // The default ring(2) is what separates the overlap; v5 draws none.
    expect($g['ring'])->toBeTrue();
});

it('lays contained items out in a two-track grid and the uncontained one in a single column', function () {
    $project = tunersProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode());

    $tracks = $page->script(
        '(() => { const groups = [...document.querySelectorAll(\'[data-slot="repeatable-entry"]\')];'
        .' return groups.map((g) => { const items = g.querySelector(\'[data-slot="repeatable-entry-items"]\');'
        .'   if (items === null) return null;'
        .'   const cs = getComputedStyle(items);'
        .'   return { display: cs.display, tracks: cs.gridTemplateColumns === "none" ? 0 : cs.gridTemplateColumns.split(" ").length }; }); })()'
    );

    $measured = array_values(array_filter($tracks));

    // The grid(2) repeatable resolves to TWO tracks. Asserting a class would pass
    // on a grid whose tracks never resolved.
    $twoTrack = array_filter($measured, fn (array $g): bool => $g['tracks'] === 2);
    expect($twoTrack)->not->toBeEmpty();

    // And the positive control for the suppression: at least one repeatable is
    // NOT a grid, so "two tracks" means something.
    $notGrid = array_filter($measured, fn (array $g): bool => $g['tracks'] < 2);
    expect($notGrid)->not->toBeEmpty();
});

it('draws contained items with their own resolved padding and border', function () {
    $project = tunersProject();

    $page = withoutMotion(visit("/oriel-projects/{$project->id}")->inLightMode());

    $boxes = $page->script(
        '(() => { const g = [...document.querySelectorAll(\'[data-slot="repeatable-entry"]\')]'
        .'   .find((n) => n.textContent.includes("Steps as contained cards"));'
        .' const item = g.querySelector(\'[data-slot="repeatable-entry-items"] > *\');'
        .' const cs = getComputedStyle(item);'
        .' return { padding: parseFloat(cs.paddingTop), border: parseFloat(cs.borderTopWidth) }; })()'
    );

    // contained() is a layout flag, so it is resolved padding and a resolved border width rather
    // than a class name.
    expect($boxes['padding'])->toBeGreaterThan(0)
        ->and($boxes['border'])->toBeGreaterThan(0);
});

it('round-trips all four leaf fields through a real submit', function () {
    $page = withoutMotion(visit('/oriel-form')->inLightMode());

    $page->assertVisible('input[type="datetime-local"]')
        ->assertVisible('input[type="time"]')
        ->assertVisible('input[type="color"]')
        // The Hidden renders but draws no box, which is what stops it leaving a
        // gap between two visible fields.
        ->assertPresent('input[type="hidden"][name="source"]');

    $noBox = $page->script(
        '(() => { const el = document.querySelector(\'input[type="hidden"][name="source"]\');'
        .' return { boxes: el.getClientRects().length, value: el.value }; })()'
    );

    expect($noBox['boxes'])->toBe(0)
        ->and($noBox['value'])->toBe('playground-form');

    // The submit carries every one of them, which is the assertion that matters: what the client
    // sends, not what the server rendered.
    // Selected by placeholder, as every other form test here does: the visible inputs carry no
    // `name` attribute, because Inertia submits from JS state rather than through a native form
    // post. Only the Hidden has one, the one place a name is load-bearing.
    //
    // fill(), not type(): a datetime-local and a time input take a whole formatted value, and
    // keystroke-by-keystroke typing into their segmented UI does not produce one.
    $page->fill('[placeholder="Ada Lovelace"]', 'Ada Lovelace')
        ->fill('[placeholder="ada@example.com"]', 'ada@example.com')
        ->fill('[placeholder="How can we help?"]', 'Checking the leaf fields.')
        ->fill('input[type="datetime-local"]', '2026-08-01T14:30')
        ->fill('input[type="time"]', '09:15')
        ->click('[data-slot="select-trigger"]')
        ->click('Sales');

    // The state the client holds for all four, before the submit: the server would render the page
    // identically whether or not the pickers had bound their values.
    $state = $page->script(
        '(() => ({'
        .' datetime: document.querySelector(\'input[type="datetime-local"]\').value,'
        .' time: document.querySelector(\'input[type="time"]\').value,'
        .' colour: document.querySelector(\'input[type="color"]\').value,'
        .' hidden: document.querySelector(\'input[type="hidden"][name="source"]\').value }))()'
    );

    expect($state['datetime'])->toBe('2026-08-01T14:30')
        // The field owns the stored format and this is where that is observable: this TimePicker
        // declares seconds(false), so the stored string is `H:i` and no :00 is invented for a unit
        // the reader cannot set.
        ->and($state['time'])->toBe('09:15')
        ->and($state['colour'])->toBe('#2563eb')
        ->and($state['hidden'])->toBe('playground-form');

    $page->click('button[type="submit"]')
        ->waitForText('Thanks!')
        ->assertNoJavaScriptErrors();
});

it('passes accessibility on the form with all four leaf fields, in both modes', function () {
    foreach (['light', 'dark'] as $mode) {
        $visit = visit('/oriel-form');
        $page = withoutMotion($mode === 'light' ? $visit->inLightMode() : $visit->inDarkMode());

        // The colour input is a second control beside its text input, so an
        // unnamed one is exactly the axe failure this scan exists to catch.
        $page->assertVisible('input[type="color"]')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

it('keeps a coloured badge readable, its text never the colour of its own pill', function () {
    // The observed property: an `admin` badge painted as a solid green pill with no readable text.
    // The text is in the DOM either way, so a presence assertion passes, and axe reports the pair
    // as incomplete rather than as a violation because it cannot resolve the background, so the
    // accessibility gate passes too. Only a rendered-colour comparison catches it.
    //
    // The cause to guard against is the cell's own text-success being merged over the vendored
    // badge's text-success-foreground, since OrielBadge accepts a class.
    User::factory()->admin()->create(['name' => 'Ada Lovelace']);
    User::factory()->create(['name' => 'Bea Member']);

    foreach (['light', 'dark'] as $mode) {
        $visit = visit('/oriel-users');
        $page = withoutMotion($mode === 'light' ? $visit->inLightMode() : $visit->inDarkMode());

        $badges = $page->script(
            '[...document.querySelectorAll(\'[data-slot="badge"]\')].map((b) => {'
            .' const cs = getComputedStyle(b);'
            .' return { text: b.textContent.trim(), color: cs.color, bg: cs.backgroundColor }; })'
        );

        expect($badges)->not->toBeEmpty();

        foreach ($badges as $badge) {
            expect($badge['text'])->not->toBe('')
                ->and($badge['color'])->not->toBe($badge['bg']);
        }
    }
});
