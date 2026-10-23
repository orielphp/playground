<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;

// The SelectColumn tail at the reader's end: a disabled option that cannot be picked, the native
// control, the lazy relationship list capped and searched, the dropdown's side and an opted-out
// wrap, each asserted as the request the client makes or the geometry the reader sees.

/** @return array{ada: User, grace: User, funded: Project, unfunded: Project} */
function seedSelectCellsBrowser(): array
{
    $ada = User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);
    $grace = User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace.hopper.at.the.navy.department@example.com']);
    User::factory()->create(['name' => 'Katherine Johnson']);
    User::factory()->create(['name' => 'Zora Neale']);
    User::factory()->unverified()->create(['name' => 'Mallory Unverified']);

    $funded = Project::factory()->create(['name' => 'Funded', 'status' => 'active', 'budget' => 1000, 'owner_id' => $ada->id, 'reviewer_id' => null, 'colour' => '#2563eb']);
    $unfunded = Project::factory()->create(['name' => 'Unfunded', 'status' => 'planned', 'budget' => null, 'owner_id' => null, 'reviewer_id' => null, 'colour' => '#f59e0b']);

    return compact('ada', 'grace', 'funded', 'unfunded');
}

/** A cell's control, by the composed accessible name it carries ("Status for Funded"). */
function selectCell(string $label, string $slot = 'table-edit-select'): string
{
    return "[data-slot=\"{$slot}\"][aria-label=\"{$label}\"]";
}

/**
 * Records every cell-edit body the client sends, and counts the ones answered; the edit rides
 * Inertia's XHR client.
 */
const RECORD_SELECT_CELL_BODIES_JS = <<<'JS'
    window.__orielSelectCellBodies = [];
    window.__orielSelectCellAnswered = 0;

    if (!window.__orielSelectCellProbe) {
        window.__orielSelectCellProbe = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string') {
                window.__orielSelectCellBodies.push(body);
                this.addEventListener('loadend', () => { window.__orielSelectCellAnswered++; });
            }
            return window.__orielSelectCellProbe.call(this, body);
        };
    }
JS;

/** The cell edit has been answered, so the row it wrote can be read back. */
const SELECT_CELL_ANSWERED = 'window.__orielSelectCellAnswered > 0';

function ownerOptionRequests(): string
{
    return <<<'JS'
(function () {
    var hits = window.performance.getEntriesByType('resource').filter(function (e) {
        return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
            && e.name.indexOf('/owner-options') !== -1;
    });

    return hits.length + '|' + hits.map(function (e) {
        var url = new URL(e.name);

        return url.pathname + url.search;
    }).join(',');
})()
JS;
}

function selectCellsOpenOptions(): string
{
    return <<<'JS'
    Array.from(document.querySelectorAll('[role="listbox"] [role="option"]'))
        .map(function (el) { return el.textContent.trim() + (el.getAttribute('aria-disabled') === 'true' || el.hasAttribute('data-disabled') ? ' (disabled)' : ''); })
        .join(' | ')
    JS;
}

it('renders the select cells and passes axe in both modes', function (string $mode) {
    seedSelectCellsBrowser();

    withoutMotion(visit('/oriel-select-cells')->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}())
        ->assertSee('Unfunded')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
})->with(['light', 'dark']);

it('offers a disabled option it will not pick, beside the same option enabled on another row', function () {
    ['unfunded' => $unfunded, 'funded' => $funded] = seedSelectCellsBrowser();

    $page = withoutMotion(visit('/oriel-select-cells')->inLightMode());
    $page->script(RECORD_SELECT_CELL_BODIES_JS);

    $page->click(selectCell('Status for Unfunded'))
        ->assertVisible('[role="listbox"]');

    expect($page->script(selectCellsOpenOptions()))->toBe('Planned | Active | Done (disabled)');

    assertOpenOverlayAccessible($page);

    // The disabled option takes no pointer, so a real click cannot land on it; the element's own
    // click is the closest a reader gets, and it sends nothing and changes nothing.
    $page->script("Array.from(document.querySelectorAll('[role=listbox] [role=option]')).find(function (el) { return el.textContent.trim() === 'Done'; }).click()");
    $page->keys('[role="listbox"]', ['Escape']);

    expect($page->script('window.__orielSelectCellBodies.length'))->toBe(0)
        ->and($unfunded->fresh()->status)->toBe('planned');

    // The positive control: the funded row offers Done, and picking it writes it.
    $page->click(selectCell('Status for Funded'))
        ->assertVisible('[role="listbox"]');

    expect($page->script(selectCellsOpenOptions()))->toBe('Planned | Active | Done');

    $page->click('[role="option"]:has-text("Done")')
        ->assertSeeIn(selectCell('Status for Funded'), 'Done')
        ->assertScript(SELECT_CELL_ANSWERED, true)
        ->assertNoJavaScriptErrors();

    expect(json_decode($page->script('window.__orielSelectCellBodies[0]'), true))->toBe(['key' => (string) $funded->id, 'column' => 'status', 'value' => 'done'])
        ->and($funded->fresh()->status)->toBe('done');
});

it('draws a native select that commits what the reader picks', function () {
    ['funded' => $funded] = seedSelectCellsBrowser();

    $page = withoutMotion(visit('/oriel-select-cells')->inLightMode());
    $page->script(RECORD_SELECT_CELL_BODIES_JS);

    $native = selectCell('Colour for Funded', 'native-select');

    $page->assertAttribute($native, 'aria-label', 'Colour for Funded')
        ->assertValue($native, '#2563eb')
        ->select($native, '#16a34a')
        ->assertScript(SELECT_CELL_ANSWERED, true)
        ->assertNoJavaScriptErrors();

    expect(json_decode($page->script('window.__orielSelectCellBodies[0]'), true))->toBe(['key' => (string) $funded->id, 'column' => 'colour', 'value' => '#16a34a'])
        ->and($funded->fresh()->colour)->toBe('#16a34a');
});

it('fetches the relationship list from its one url, capped, opens it above the cell, and searches on the server', function () {
    ['unfunded' => $unfunded, 'grace' => $grace] = seedSelectCellsBrowser();

    $page = withoutMotion(visit('/oriel-select-cells')->inLightMode());
    $page->script(RECORD_SELECT_CELL_BODIES_JS);

    // The held label rode the cell: nothing is fetched to paint the page.
    expect($page->script(ownerOptionRequests()))->toBe('0|');

    $input = selectCell('Owner for Unfunded', 'table-edit-select-search');

    $page->click($input)
        ->assertVisible('[role="option"]:has-text("Grace Hopper")');

    // One url for every row, no key in it; three of the four verified people, the cap, and never
    // the unverified one.
    expect($page->script(ownerOptionRequests()))->toBe('1|/oriel-select-cells/owner-options?search=')
        ->and($page->script(selectCellsOpenOptions()))->toBe('Unowned | Ada Lovelace | Grace Hopper | Katherine Johnson');

    // position('top'): the list paints above its anchor, not below it. Measured once the popper has
    // settled, since it re-places itself after the fetched options grow it.
    $geometry = $page->script(<<<'JS'
    async () => {
        var input = document.querySelector('[data-slot="table-edit-select-search"][aria-label="Owner for Unfunded"]');
        var anchor = input.closest('[data-slot="table-edit-select-combobox"]').firstElementChild;
        var list = document.querySelector('[data-slot="table-edit-select-listbox"]');
        var read = function () {
            var a = anchor.getBoundingClientRect();
            var l = list.getBoundingClientRect();
            return [Math.round(l.bottom), Math.round(a.top), Math.round(l.height), list.getAttribute('data-side')];
        };
        for (var i = 0; i < 30 && read()[0] > read()[1]; i++) {
            await new Promise(function (resolve) { setTimeout(resolve, 20); });
        }
        return read();
    }
    JS);

    expect($geometry[3])->toBe('top')
        ->and($geometry[2])->toBeGreaterThan(0)
        ->and($geometry[0])->toBeLessThanOrEqual($geometry[1]);

    // The term goes to the server, which narrows the list; Ada leaving is something only the
    // server's answer can do.
    $page->fill($input, 'grac')
        ->assertDontSee('Ada Lovelace')
        ->assertVisible('[role="option"]:has-text("Grace Hopper")');

    expect($page->script(ownerOptionRequests()))->toBe('2|/oriel-select-cells/owner-options?search=,/oriel-select-cells/owner-options?search=grac');

    $page->click('[role="option"]:has-text("Grace Hopper")')
        ->assertScript(SELECT_CELL_ANSWERED, true)
        ->assertNoJavaScriptErrors();

    expect(json_decode($page->script('window.__orielSelectCellBodies[0]'), true))->toBe(['key' => (string) $unfunded->id, 'column' => 'owner_id', 'value' => (string) $grace->id])
        ->and($unfunded->fresh()->owner_id)->toBe($grace->id);
});

it('says the column own words when a search matches nobody', function () {
    seedSelectCellsBrowser();

    $page = withoutMotion(visit('/oriel-select-cells')->inLightMode());
    $input = selectCell('Owner for Unfunded', 'table-edit-select-search');

    $page->click($input)
        ->assertVisible('[role="option"]:has-text("Ada Lovelace")')
        ->fill($input, 'zzzz')
        ->assertSeeIn('[data-slot="table-edit-select-no-results"]', 'Nobody by that name')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('truncates a long label to the trigger width when wrapping is off, and leaves a wrapping list whole', function () {
    seedSelectCellsBrowser();

    $page = withoutMotion(visit('/oriel-select-cells')->inLightMode());

    $measure = <<<'JS'
    (function () {
        var trigger = document.querySelector('[aria-expanded="true"][data-slot="table-edit-select"]').getBoundingClientRect();
        var list = document.querySelector('[role="listbox"]').getBoundingClientRect();
        var labels = Array.from(document.querySelectorAll('[role="listbox"] [data-slot="table-edit-select-option-label"]'));
        return {
            listWidth: Math.round(list.width),
            triggerWidth: Math.round(trigger.width),
            clipped: labels.filter(function (l) { return l.scrollWidth > l.clientWidth; }).length,
            tallest: Math.max.apply(null, labels.map(function (l) { return Math.round(l.getBoundingClientRect().height); })),
            lineHeight: Math.round(parseFloat(getComputedStyle(labels[0]).lineHeight)),
        };
    })()
    JS;

    $page->click(selectCell('Reviewer for Funded'))
        ->assertVisible('[role="listbox"]');

    $truncated = $page->script($measure);

    // The list is pinned to its trigger, Grace's long address is cut, and no label takes a second
    // line.
    expect(abs($truncated['listWidth'] - $truncated['triggerWidth']))->toBeLessThanOrEqual(1)
        ->and($truncated['clipped'])->toBeGreaterThan(0)
        ->and($truncated['tallest'])->toBeLessThanOrEqual($truncated['lineHeight']);

    assertOpenOverlayAccessible($page);
    $page->keys('[role="listbox"]', ['Escape']);

    // The positive control: the status list, which wraps by default, clips nothing.
    $page->click(selectCell('Status for Funded'))
        ->assertVisible('[role="listbox"]');

    expect($page->script($measure)['clipped'])->toBe(0);
});
