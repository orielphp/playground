<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;

/**
 * The author attribute bag on all five of its landing points, painted rather than serialized.
 *
 * What only a browser can see here is the element the bag reaches. The core suite proves the key
 * leaves PHP and the renderer's unit suite proves it lands on the component's root, but neither
 * can say that the modal's card and the modal's backdrop are two different boxes on the page: that
 * is a portalled DOM that only exists once a dialog is open. Every reach assertion below therefore
 * carries its opposite on the sibling element, because "the window bag is present" passes just as
 * happily on a bag that landed on everything.
 *
 * The keys are all `data-`, which is the ordinary use. The channel is raw and would carry an
 * `onclick` identically; that property is asserted in core's `ExtraAttributesTest`, where it
 * belongs, rather than by painting an event handler onto a demo page.
 */
it('puts an author bag on a field wrapper and not on its control', function () {
    $page = awaitMounted(visit('/oriel-form')->inLightMode());

    $probe = $page->script(<<<'JS'
        (() => {
            const wrapper = document.querySelector('[data-testid="contact-name-wrapper"]');

            return {
                wrapperFound: wrapper !== null,
                wrapperIsTheFrame: wrapper?.getAttribute('data-slot') ?? null,
                demoKey: wrapper?.getAttribute('data-demo-field') ?? null,
                // The control inside it takes only its own bag, extraInputAttributes(), so the
                // wrapper's key reaching the input would be a bag that landed on everything.
                controlCarriesIt: wrapper?.querySelector('input')?.hasAttribute('data-demo-field') ?? null,
            };
        })()
    JS);

    expect($probe['wrapperFound'])->toBeTrue()
        ->and($probe['wrapperIsTheFrame'])->toBe('field')
        ->and($probe['demoKey'])->toBe('name')
        ->and($probe['controlCarriesIt'])->toBeFalse();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('puts an author bag on an entry wrapper and not on its value', function () {
    $project = Project::factory()->create(['name' => 'Bagged project', 'status' => 'active']);

    $page = awaitMounted(visit("/oriel-projects/{$project->getKey()}")->inLightMode());

    $probe = $page->script(<<<'JS'
        (() => {
            const wrapper = document.querySelector('[data-testid="project-due-entry"]');

            return {
                wrapperFound: wrapper !== null,
                wrapperIsTheFrame: wrapper?.getAttribute('data-slot') ?? null,
                demoKey: wrapper?.getAttribute('data-demo-entry') ?? null,
                valueCarriesIt: wrapper?.querySelector('[data-slot="entry-value"]')?.hasAttribute('data-demo-entry') ?? null,
            };
        })()
    JS);

    expect($probe['wrapperFound'])->toBeTrue()
        ->and($probe['wrapperIsTheFrame'])->toBe('entry')
        ->and($probe['demoKey'])->toBe('due_date')
        ->and($probe['valueCarriesIt'])->toBeFalse();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('puts three separate bags on the trigger, the modal card and the backdrop', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $trigger = $page->script(<<<'JS'
        (() => {
            const el = document.querySelector('[data-testid="bagged-trigger"]');

            return { tag: el?.tagName ?? null, bag: el?.getAttribute('data-demo-bag') ?? null };
        })()
    JS);

    expect($trigger['tag'])->toBe('BUTTON')
        ->and($trigger['bag'])->toBe('trigger');

    $page->click('Open a modal wearing author attributes')
        ->assertVisible('[data-testid="bagged-window"]');

    // The three-way separation, which is the whole point of keeping three bags. Each element is
    // asserted to carry its key and not its siblings', so a bag that merged onto one element fails
    // here rather than passing quietly.
    $open = $page->script(<<<'JS'
        (() => {
            const win = document.querySelector('[data-testid="bagged-window"]');
            const overlay = document.querySelector('[data-testid="bagged-overlay"]');

            return {
                windowBag: win?.getAttribute('data-demo-bag') ?? null,
                windowIsTheCard: win?.getAttribute('data-slot') ?? null,
                overlayBag: overlay?.getAttribute('data-demo-bag') ?? null,
                overlayIsTheBackdrop: overlay?.getAttribute('data-slot') ?? null,
                windowAndOverlayAreDifferentElements: win !== null && overlay !== null && win !== overlay,
                overlayDidNotTakeTheWindowKey: overlay?.getAttribute('data-testid') !== 'bagged-window',
            };
        })()
    JS);

    expect($open['windowBag'])->toBe('window')
        ->and($open['windowIsTheCard'])->toBe('dialog-content')
        ->and($open['overlayBag'])->toBe('overlay')
        ->and($open['overlayIsTheBackdrop'])->toBe('dialog-overlay')
        ->and($open['windowAndOverlayAreDifferentElements'])->toBeTrue()
        ->and($open['overlayDidNotTakeTheWindowKey'])->toBeTrue();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('passes axe with the bagged modal open, in both modes', function (string $mode) {
    $page = withoutMotion($mode === 'dark'
        ? visit('/oriel-actions')->inDarkMode()
        : visit('/oriel-actions')->inLightMode());

    $page->click('Open a modal wearing author attributes')
        ->assertVisible('[data-testid="bagged-window"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
})->with(['light', 'dark']);

it('puts a column bag on its own heading cell and body cells and on no other column', function () {
    Project::factory()->count(3)->create();

    $page = visit('/oriel-column-groups')->inLightMode()->assertSee('Project');

    $probe = $page->script(<<<'JS'
        (() => {
            const heading = document.querySelector('[data-testid="project-heading"]');
            const cells = [...document.querySelectorAll('[data-testid="project-cell"]')];
            const rows = document.querySelectorAll('tbody tr').length;

            return {
                headingTag: heading?.tagName ?? null,
                headingIsTheLeaf: heading?.getAttribute('data-oriel-col-key') ?? null,
                headingBag: heading?.getAttribute('data-demo-bag') ?? null,
                cellTags: [...new Set(cells.map((cell) => cell.tagName))],
                cellBags: [...new Set(cells.map((cell) => cell.getAttribute('data-demo-bag')))],
                everyRowHasOne: rows > 0 && cells.length === rows,
                theHeadingBagIsNotOnACell: cells.every((cell) => cell.getAttribute('data-demo-bag') !== 'column-header'),
                siblingHeadingsCarryNone: [...document.querySelectorAll('th[data-oriel-col]')]
                    .filter((th) => th !== heading)
                    .every((th) => !th.hasAttribute('data-demo-bag')),
            };
        })()
    JS);

    expect($probe['headingTag'])->toBe('TH')
        ->and($probe['headingIsTheLeaf'])->toBe('name')
        ->and($probe['headingBag'])->toBe('column-header')
        ->and($probe['cellTags'])->toBe(['TD'])
        ->and($probe['cellBags'])->toBe(['column-cell'])
        ->and($probe['everyRowHasOne'])->toBeTrue()
        ->and($probe['theHeadingBagIsNotOnACell'])->toBeTrue()
        ->and($probe['siblingHeadingsCarryNone'])->toBeTrue();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('puts an image bag on each drawn <img> of a column and of an entry, and on neither the cell nor the wrapper', function () {
    $owner = User::factory()->create(['name' => 'Ada Lovelace']);
    $project = Project::factory()->create(['name' => 'Imaged project', 'owner_id' => $owner->getKey()]);
    $project->collaborators()->sync(User::factory()->count(2)->create()->modelKeys());

    $page = awaitMounted(visit('/oriel-projects')->inLightMode());

    $table = $page->script(<<<'JS'
        (() => {
            const images = [...document.querySelectorAll('[data-testid="collaborator-img"]')];

            return {
                count: images.length,
                tags: [...new Set(images.map((img) => img.tagName))],
                bag: [...new Set(images.map((img) => img.getAttribute('data-demo-bag')))],
                noCellCarriesIt: [...document.querySelectorAll('td, [data-slot="table-image-stack"]')].every((el) => !el.hasAttribute('data-demo-bag')),
                overflowDoesNot: [...document.querySelectorAll('[data-slot="table-image-stack-overflow"]')].every((el) => !el.hasAttribute('data-testid')),
            };
        })()
    JS);

    expect($table['count'])->toBeGreaterThan(0)
        ->and($table['tags'])->toBe(['IMG'])
        ->and($table['bag'])->toBe(['img'])
        ->and($table['noCellCarriesIt'])->toBeTrue()
        ->and($table['overflowDoesNot'])->toBeTrue();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();

    $view = awaitMounted(visit("/oriel-projects/{$project->getKey()}")->inLightMode());

    $entry = $view->script(<<<'JS'
        (() => {
            const img = document.querySelector('[data-testid="owner-avatar-img"]');

            return {
                tag: img?.tagName ?? null,
                bag: img?.getAttribute('data-demo-bag') ?? null,
                insideAnEntry: img?.closest('[data-slot="entry"]') !== null,
                wrapperCarriesIt: img?.closest('[data-slot="entry"]')?.hasAttribute('data-demo-bag') ?? null,
            };
        })()
    JS);

    expect($entry['tag'])->toBe('IMG')
        ->and($entry['bag'])->toBe('img')
        ->and($entry['insideAnEntry'])->toBeTrue()
        ->and($entry['wrapperCarriesIt'])->toBeFalse();

    $view->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('puts an action group bag on its menu button and a nested group bag on its submenu trigger', function () {
    $page = withoutMotion(visit('/oriel-actions')->inLightMode());

    $closed = $page->script(<<<'JS'
        (() => {
            const el = document.querySelector('[data-testid="bagged-group"]');

            return {
                tag: el?.tagName ?? null,
                bag: el?.getAttribute('data-demo-bag') ?? null,
                label: el?.textContent?.trim() ?? null,
                hasMenuState: el?.hasAttribute('aria-haspopup') ?? null,
            };
        })()
    JS);

    expect($closed['tag'])->toBe('BUTTON')
        ->and($closed['bag'])->toBe('group')
        ->and($closed['label'])->toBe('More actions')
        ->and($closed['hasMenuState'])->toBeTrue();

    $page->click('[data-testid="bagged-group"]')->assertVisible('[data-testid="bagged-submenu"]');

    $open = $page->script(<<<'JS'
        (() => {
            const sub = document.querySelector('[data-testid="bagged-submenu"]');
            const root = document.querySelector('[data-testid="bagged-group"]');

            return {
                subSlot: sub?.getAttribute('data-slot') ?? null,
                subBag: sub?.getAttribute('data-demo-bag') ?? null,
                rootStillItsOwn: root?.getAttribute('data-demo-bag') ?? null,
                twoElements: sub !== null && root !== null && sub !== root,
                itemsCarryNone: [...document.querySelectorAll('[data-slot="dropdown-menu-item"]')].every((item) => !item.hasAttribute('data-demo-bag')),
            };
        })()
    JS);

    expect($open['subSlot'])->toBe('dropdown-menu-sub-trigger')
        ->and($open['subBag'])->toBe('submenu')
        ->and($open['rootStillItsOwn'])->toBe('group')
        ->and($open['twoElements'])->toBeTrue()
        ->and($open['itemsCarryNone'])->toBeTrue();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('puts a date picker bag on the button that opens the calendar and not on the field wrapper or the panel', function () {
    $page = withoutMotion(visit('/oriel-form')->inLightMode());

    $closed = $page->script(<<<'JS'
        (() => {
            const trigger = document.querySelector('[data-testid="follow-up-trigger"]');

            return {
                tag: trigger?.tagName ?? null,
                slot: trigger?.getAttribute('data-slot') ?? null,
                bag: trigger?.getAttribute('data-demo-bag') ?? null,
                accessibleName: trigger?.getAttribute('aria-label') ?? null,
                wrapperCarriesIt: trigger?.closest('[data-slot="field"]')?.hasAttribute('data-demo-bag') ?? null,
                onlyOne: document.querySelectorAll('[data-demo-bag="trigger"]').length,
            };
        })()
    JS);

    expect($closed['tag'])->toBe('BUTTON')
        ->and($closed['slot'])->toBe('popover-trigger')
        ->and($closed['bag'])->toBe('trigger')
        ->and($closed['accessibleName'])->toBe('Follow-up slot')
        ->and($closed['wrapperCarriesIt'])->toBeFalse()
        ->and($closed['onlyOne'])->toBe(1);

    $page->click('[data-testid="follow-up-trigger"]')->assertVisible('[data-slot="popover-content"]');

    $open = $page->script(<<<'JS'
        (() => {
            const panel = document.querySelector('[data-slot="popover-content"]');

            return { panelCarriesIt: panel?.hasAttribute('data-demo-bag') ?? null };
        })()
    JS);

    expect($open['panelCarriesIt'])->toBeFalse();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('puts the table record link bag on each row anchor and not on the row or its other cells', function () {
    Project::factory()->count(3)->create();

    $page = awaitMounted(visit('/oriel-projects')->inLightMode());

    $probe = $page->script(<<<'JS'
        (() => {
            const anchors = [...document.querySelectorAll('[data-testid="project-row-link"]')];
            const rows = document.querySelectorAll('tbody tr').length;

            return {
                everyRowHasOne: rows > 0 && anchors.length === rows,
                tags: [...new Set(anchors.map((a) => a.tagName))],
                slots: [...new Set(anchors.map((a) => a.getAttribute('data-slot')))],
                bags: [...new Set(anchors.map((a) => a.getAttribute('data-demo-bag')))],
                hrefIsTheRecordUrl: anchors.every((a) => /\/oriel-projects\/\d+/.test(a.getAttribute('href') ?? '')),
                rowsAndCellsCarryNone: [...document.querySelectorAll('tbody tr, tbody td')].every((el) => !el.hasAttribute('data-demo-bag')),
            };
        })()
    JS);

    expect($probe['everyRowHasOne'])->toBeTrue()
        ->and($probe['tags'])->toBe(['A'])
        ->and($probe['slots'])->toBe(['table-row-link'])
        ->and($probe['bags'])->toBe(['record-link'])
        ->and($probe['hrefIsTheRecordUrl'])->toBeTrue()
        ->and($probe['rowsAndCellsCarryNone'])->toBeTrue();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('puts the input bag on the control and not on the wrapper, and keeps the label bound to it', function () {
    $page = awaitMounted(visit('/oriel-form')->inLightMode());

    $probe = $page->script(<<<'JS'
        (() => {
            const control = document.querySelector('[data-testid="contact-name-input"]');
            const wrapper = document.querySelector('[data-testid="contact-name-wrapper"]');
            const label = wrapper?.querySelector('label');

            return {
                tag: control?.tagName ?? null,
                bag: control?.getAttribute('data-demo-input') ?? null,
                insideTheWrapper: wrapper?.contains(control) ?? null,
                wrapperCarriesTheInputBag: wrapper?.hasAttribute('data-demo-input') ?? null,
                controlCarriesTheWrapperBag: control?.hasAttribute('data-demo-field') ?? null,
                labelStillNamesIt: label?.getAttribute('for') === control?.id && (control?.id ?? '') !== '',
            };
        })()
    JS);

    expect($probe['tag'])->toBe('INPUT')
        ->and($probe['bag'])->toBe('name')
        ->and($probe['insideTheWrapper'])->toBeTrue()
        ->and($probe['wrapperCarriesTheInputBag'])->toBeFalse()
        ->and($probe['controlCarriesTheWrapperBag'])->toBeFalse()
        ->and($probe['labelStillNamesIt'])->toBeTrue();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('puts one input bag on every option control of a radio group, a checkbox list and toggle buttons', function () {
    $page = withoutMotion(visit('/oriel-profile')->inLightMode());
    $page->click('[data-oriel-tab-trigger="preferences"]')->assertVisible('[data-slot="playground-address"]');

    $probe = $page->script(<<<'JS'
        (() => {
            const options = (testid) => [...document.querySelectorAll(`[data-testid="${testid}"]`)];
            const describe = (testid, expected) => {
                const found = options(testid);

                return {
                    count: found.length,
                    allMatch: found.length > 0 && found.every((el) => el.matches(expected)),
                    bags: [...new Set(found.map((el) => el.getAttribute('data-demo-bag')))],
                    // The wrapper around the field holds the group, not the bag.
                    wrapperCarriesIt: found.some((el) => el.closest('[data-slot="field"]')?.hasAttribute('data-demo-bag')),
                };
            };

            return {
                radio: describe('contact-option', 'button[role="radio"]'),
                list: describe('interest-option', 'button[role="checkbox"]'),
                toggles: describe('visibility-option', 'input[type="radio"]'),
            };
        })()
    JS);

    expect($probe['radio']['count'])->toBe(3)
        ->and($probe['radio']['allMatch'])->toBeTrue()
        ->and($probe['radio']['bags'])->toBe(['option'])
        ->and($probe['radio']['wrapperCarriesIt'])->toBeFalse()
        ->and($probe['list']['count'])->toBe(5)
        ->and($probe['list']['allMatch'])->toBeTrue()
        ->and($probe['list']['wrapperCarriesIt'])->toBeFalse()
        ->and($probe['toggles']['count'])->toBe(3)
        ->and($probe['toggles']['allMatch'])->toBeTrue()
        ->and($probe['toggles']['wrapperCarriesIt'])->toBeFalse();

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('puts the input bag on a select trigger, a file input and a tag entry, and on no wrapper', function () {
    $probe = function (string $uri, string $testid, ?string $tab = null): array {
        $page = withoutMotion(visit($uri)->inLightMode());

        if ($tab !== null) {
            $page->click($tab);
        }

        $result = $page->script(<<<JS
            (() => {
                const control = document.querySelector('[data-testid="{$testid}"]');
                const frame = control?.closest('[data-slot="field"]');

                return {
                    tag: control?.tagName ?? null,
                    type: control?.getAttribute('role') ?? control?.getAttribute('type') ?? null,
                    bag: control?.getAttribute('data-demo-bag') ?? null,
                    labelled: frame?.querySelector('label') !== null,
                    wrapperCarriesIt: frame?.hasAttribute('data-demo-bag') ?? null,
                };
            })()
        JS);

        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();

        return $result;
    };

    $select = $probe('/oriel-form', 'topic-control');
    $file = $probe('/oriel-gallery', 'contract-control');
    $tags = $probe('/oriel-profile', 'skills-control', '[data-oriel-tab-trigger="expertise"]');

    expect($select['tag'])->toBe('BUTTON')
        ->and($select['type'])->toBe('combobox')
        ->and($select['bag'])->toBe('input')
        ->and($select['wrapperCarriesIt'])->toBeFalse()
        ->and($file['tag'])->toBe('INPUT')
        ->and($file['type'])->toBe('file')
        ->and($file['bag'])->toBe('input')
        ->and($file['wrapperCarriesIt'])->toBeFalse()
        ->and($tags['tag'])->toBe('INPUT')
        ->and($tags['bag'])->toBe('input')
        ->and($tags['wrapperCarriesIt'])->toBeFalse();
});

it('puts the input bag on each editable cell control and on no cell', function () {
    Project::factory()->count(2)->create();

    $probe = function (string $uri, array $testids): array {
        $page = withoutMotion(visit($uri)->inLightMode());
        $encoded = json_encode($testids);

        $result = $page->script(<<<JS
            (() => {
                return Object.fromEntries({$encoded}.map((id) => {
                    const controls = [...document.querySelectorAll('[data-testid="' + id + '"]')];

                    return [id, {
                        count: controls.length,
                        tags: [...new Set(controls.map((el) => el.tagName))],
                        bags: [...new Set(controls.map((el) => el.getAttribute('data-demo-bag')))],
                        inCells: controls.every((el) => el.closest('td') !== null),
                        cellsCarryIt: controls.some((el) => el.closest('td')?.hasAttribute('data-demo-bag')),
                    }];
                }));
            })()
        JS);

        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();

        return $result;
    };

    $cells = $probe('/oriel-select-cells', ['status-control', 'colour-control', 'owner-control']);
    $projects = $probe('/oriel-projects', ['code-control']);

    expect($cells['status-control']['count'])->toBeGreaterThan(0)
        ->and($cells['status-control']['tags'])->toBe(['BUTTON'])
        ->and($cells['colour-control']['tags'])->toBe(['SELECT'])
        ->and($cells['owner-control']['tags'])->toBe(['INPUT'])
        ->and($projects['code-control']['tags'])->toBe(['INPUT']);

    foreach ([...$cells, ...$projects] as $control) {
        expect($control['count'])->toBeGreaterThan(0)
            ->and($control['bags'])->toBe(['input'])
            ->and($control['inCells'])->toBeTrue()
            ->and($control['cellsCarryIt'])->toBeFalse();
    }
});
