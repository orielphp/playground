<?php

declare(strict_types=1);
use App\Models\Project;
use App\Models\Task;

// v5's item-container flags: addable(), deletable(), reorderable() on by default,
// reorderableWithButtons(), reorderableWithDragAndDrop() and the Builder's blockIcons(). Every
// OFF state is painted on /oriel-item-flags; each test asserts the state a reader sees, beside a
// positive control from a field on the same page where the control is on.

const FLAGS_PAGE = '/oriel-item-flags';

function flagField(string $name): string
{
    return '[data-oriel-repeater="'.$name.'"]';
}

/** Each named field's row values, in painted order. */
function rowValues(string $name): string
{
    return <<<JS
        Array.from(document.querySelectorAll('[data-oriel-repeater="{$name}"] [data-slot="oriel-repeater-item"]'))
            .map(function (item) { return item.querySelector('input').value; })
    JS;
}

it('reorders the roster from the keyboard alone, focus following the pressed button', function () {
    $page = withoutMotion(visit(FLAGS_PAGE)->inLightMode());

    $down = flagField('roster').' [data-slot="oriel-repeater-item"] >> nth=0 >> [data-oriel-repeater-move="down"]';

    // The pair sits in the row's header, before its field, and the first row's up button is
    // disabled, so one Shift+Tab back from the field lands on its down button.
    $page->click(flagField('roster').' [data-slot="oriel-repeater-item"] >> nth=0 >> input')
        ->keys(flagField('roster').' [data-slot="oriel-repeater-item"] >> nth=0 >> input', ['Shift+Tab'])
        ->assertScript('document.activeElement.getAttribute("data-oriel-repeater-move")', 'down')
        ->keys($down, ['Enter']);

    expect($page->script(rowValues('roster')))->toBe(['Grace', 'Ada', 'Linus']);

    // Focus rode the row to its new place and stayed on its down button.
    $page->assertScript('document.activeElement.closest("[data-slot=oriel-repeater-item]").querySelector("input").value', 'Ada')
        ->assertScript('document.activeElement.getAttribute("data-oriel-repeater-move")', 'down');

    // Down again reaches the end, disabling the button, so focus passes to its partner.
    $page->keys(':focus', ['Enter']);

    expect($page->script(rowValues('roster')))->toBe(['Grace', 'Linus', 'Ada']);

    $page->assertScript('document.activeElement.getAttribute("data-oriel-repeater-move")', 'up')
        ->assertScript('document.activeElement.closest("[data-slot=oriel-repeater-item]").querySelector("input").value', 'Ada')
        ->assertNoJavaScriptErrors();
});

it('drops the table\'s actions column when no row has a control for it, with no empty column left', function () {
    $geometry = withoutMotion(visit(FLAGS_PAGE)->inLightMode())->script(<<<'JS'
        (function () {
            var table = document.querySelector('[data-oriel-repeater="costs"] table');
            var row = table.querySelector('tbody tr');
            var cells = row.querySelectorAll('td');
            var last = cells[cells.length - 1].getBoundingClientRect();

            return {
                headers: table.querySelectorAll('thead th').length,
                cells: cells.length,
                lastCellEndsTheRow: Math.abs(last.right - row.getBoundingClientRect().right) < 1,
                reorderCellHasPair: cells[0].querySelectorAll('[data-oriel-repeater-move]').length,
            };
        })()
    JS);

    // Reorder, Item, Amount: three, where the default adds a fourth, the actions column.
    expect($geometry)->toBe(['headers' => 3, 'cells' => 3, 'lastCellEndsTheRow' => true, 'reorderCellHasPair' => 2]);
});

it('resolves no header band on the frozen builder, and one on the icon builder', function () {
    $bands = withoutMotion(visit(FLAGS_PAGE)->inLightMode())->script(<<<'JS'
        Array.from(document.querySelectorAll('[data-slot="oriel-builder-item"]')).map(function (item) {
            var header = item.querySelector('[data-slot="oriel-builder-item-header"]');
            var content = header === null ? item.firstElementChild : header.nextElementSibling;

            return { hasHeader: header !== null, paddingTop: window.getComputedStyle(content).paddingTop };
        })
    JS);

    expect($bands)->toBe([
        ['hasHeader' => true, 'paddingTop' => '16px'],
        ['hasHeader' => true, 'paddingTop' => '16px'],
        ['hasHeader' => false, 'paddingTop' => '0px'],
    ]);
});

it('passes axe with every flag state painted, in light mode', function () {
    withoutMotion(visit(FLAGS_PAGE)->inLightMode())->assertNoAccessibilityIssues();
});

it('passes axe with every flag state painted, in dark mode', function () {
    withoutMotion(visit(FLAGS_PAGE)->inDarkMode())->assertNoAccessibilityIssues();
});

// The locked page: a relationship-backed repeater whose flags hold at the server. The pointer and
// the keyboard reorder through the buttons; a request that adds a task is refused whole.

function lockedTasksProject(): Project
{
    $project = Project::factory()->create(['name' => 'Renderer audit']);

    foreach (['Alpha' => 10, 'Beta' => 20, 'Gamma' => 30] as $title => $position) {
        Task::factory()->create(['project_id' => $project->id, 'title' => $title, 'position' => $position]);
    }

    return $project;
}

it('passes axe on the locked page in both modes', function () {
    lockedTasksProject();

    withoutMotion(visit('/oriel-locked-tasks')->inLightMode())->assertNoAccessibilityIssues();
    withoutMotion(visit('/oriel-locked-tasks')->inDarkMode())->assertNoAccessibilityIssues();
});

it('centres every row control on the row\'s input in the simple and table layouts', function () {
    // The controls sit beside the input, and the input sits below its visually hidden label's
    // row, so each control is measured against the input itself rather than the row's top.
    $offsets = withoutMotion(visit(FLAGS_PAGE)->inLightMode())->script(<<<'JS'
        ['tags', 'costs'].map(function (name) {
            var row = document.querySelector('[data-oriel-repeater="' + name + '"] [data-slot="oriel-repeater-item"]');
            var centre = function (element) { var box = element.getBoundingClientRect(); return box.top + box.height / 2; };
            var input = centre(row.querySelector('input'));

            return Array.from(row.querySelectorAll('[data-oriel-repeater-grip], [data-oriel-repeater-move], [aria-label^="Remove item"]'))
                .map(function (control) { return Math.round(Math.abs(centre(control) - input)); });
        })
    JS);

    // Tags: grip, up, down, remove. Costs: grip, up, down (no remove, deletable(false)).
    expect($offsets)->toBe([[0, 0, 0, 0], [0, 0, 0]]);
});

// Round 24, R2-03. A repeater and a builder drew their own bare label and none of the field
// wrapper's chrome, so a hint, its icon and its tooltip were on the wire and never painted.
it('paints a repeater\'s and a builder\'s hint at the trailing edge of the label row, in both modes', function () {
    foreach ([fn ($page) => $page->inLightMode(), fn ($page) => $page->inDarkMode()] as $mode) {
        $page = withoutMotion($mode(visit(FLAGS_PAGE)));

        $geometry = $page->script(<<<'JS'
            (function () {
                function read(selector) {
                    var field = document.querySelector(selector);
                    var row = field.querySelector('[data-slot="field-label-row"]');
                    var label = row.querySelector('[data-slot="field-label"]');
                    var hint = row.querySelector('[data-slot="field-hint"]');
                    var icon = row.querySelector('[data-slot="field-hint-icon"]');

                    return {
                        hint: hint === null ? null : hint.firstElementChild.textContent.trim(),
                        iconName: icon === null ? null : icon.querySelector('.sr-only').textContent.trim(),
                        sameRow: hint !== null && Math.abs(hint.getBoundingClientRect().top - label.getBoundingClientRect().top) < 24,
                        trailing: hint !== null && hint.getBoundingClientRect().left > label.getBoundingClientRect().right,
                        hintRightEdge: hint === null ? null : Math.round(hint.getBoundingClientRect().right),
                        rowRightEdge: Math.round(row.getBoundingClientRect().right),
                    };
                }

                return {
                    repeater: read('[data-oriel-repeater="pinned"]'),
                    builder: read('[data-oriel-builder="page"]'),
                    // POSITIVE CONTROL: a repeater that sets no hint draws none.
                    bare: document.querySelector('[data-oriel-repeater="agenda"] [data-slot="field-hint"]') === null,
                };
            })()
        JS);

        expect($geometry['repeater']['hint'])->toBe('Up to five')
            ->and($geometry['repeater']['iconName'])->toBe('About the limit')
            ->and($geometry['builder']['hint'])->toBe('Blocks keep their order')
            ->and($geometry['builder']['iconName'])->toBe('About the order')
            ->and($geometry['bare'])->toBeTrue();

        foreach (['repeater', 'builder'] as $kind) {
            expect($geometry[$kind]['sameRow'])->toBeTrue()
                ->and($geometry[$kind]['trailing'])->toBeTrue()
                // At the trailing edge: the hint ends where the row does.
                ->and($geometry[$kind]['hintRightEdge'])->toBe($geometry[$kind]['rowRightEdge']);
        }

        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    }
});
