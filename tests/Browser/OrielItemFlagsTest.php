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

/** Each named field's painted controls, counted per kind. */
const FLAG_CONTROLS_JS = <<<'JS'
    (function () {
        var fields = {};

        document.querySelectorAll('[data-oriel-repeater], [data-oriel-builder]').forEach(function (field) {
            var name = field.getAttribute('data-oriel-repeater') || field.getAttribute('data-oriel-builder');
            var count = function (selector) { return field.querySelectorAll(selector).length; };

            fields[name] = {
                items: count('[data-slot="oriel-repeater-item"], [data-slot="oriel-builder-item"]'),
                grips: count('[data-oriel-repeater-grip], [data-oriel-builder-grip]'),
                up: count('[data-oriel-repeater-move="up"], [data-oriel-builder-move="up"]'),
                down: count('[data-oriel-repeater-move="down"], [data-oriel-builder-move="down"]'),
                remove: count('[aria-label^="Remove item"], [aria-label^="Remove block"]'),
                add: count('[data-slot="oriel-repeater-add"], [data-slot="oriel-builder-add"]'),
                headers: count('[data-slot="oriel-repeater-item-header"], [data-slot="oriel-builder-item-header"]'),
                icons: count('[data-slot="oriel-builder-item-icon"]'),
            };
        });

        return fields;
    })()
JS;

/** Each named field's row values, in painted order. */
function rowValues(string $name): string
{
    return <<<JS
        Array.from(document.querySelectorAll('[data-oriel-repeater="{$name}"] [data-slot="oriel-repeater-item"]'))
            .map(function (item) { return item.querySelector('input').value; })
    JS;
}

const RECORD_FLAG_BODIES_JS = <<<'JS'
    window.__orielBodies = [];

    if (!window.__orielSendProbe) {
        window.__orielSendProbe = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string') {
                window.__orielBodies.push(body);
            }
            return window.__orielSendProbe.call(this, body);
        };
    }
JS;

it('paints each flag\'s OFF state beside a field where the control is on', function () {
    $fields = withoutMotion(visit(FLAGS_PAGE)->inLightMode())->script(FLAG_CONTROLS_JS);

    // Reorder is on by default: the agenda has the grip AND the button pair; the pinned list,
    // reorderable(false), has neither.
    expect($fields['agenda'])->toMatchArray(['items' => 3, 'grips' => 3, 'up' => 3, 'down' => 3, 'remove' => 3, 'add' => 1])
        ->and($fields['pinned'])->toMatchArray(['items' => 2, 'grips' => 0, 'up' => 0, 'down' => 0, 'remove' => 2, 'add' => 1]);

    // The roster: drag and drop off, buttons on, nothing added or removed.
    expect($fields['roster'])->toMatchArray(['items' => 3, 'grips' => 0, 'up' => 3, 'down' => 3, 'remove' => 0, 'add' => 0]);

    // The icon builder draws its icons and no remove control; the frozen builder has no picker and,
    // with nothing left to hold, no header.
    expect($fields['page'])->toMatchArray(['items' => 2, 'icons' => 2, 'remove' => 0, 'add' => 1, 'up' => 2])
        ->and($fields['frozen'])->toMatchArray(['items' => 1, 'headers' => 0, 'add' => 0, 'grips' => 0, 'remove' => 0]);
});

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

it('keeps the grip\'s arrow keys working beside the buttons', function () {
    $page = withoutMotion(visit(FLAGS_PAGE)->inLightMode());

    $grip = flagField('agenda').' [data-slot="oriel-repeater-item"] >> nth=2 >> [data-oriel-repeater-grip]';

    $page->click($grip)->keys($grip, ['ArrowUp']);

    expect($page->script(rowValues('agenda')))->toBe(['Welcome', 'Questions', 'Roadmap']);
});

it('submits the order the buttons made, in the request the client sends', function () {
    $page = withoutMotion(visit(FLAGS_PAGE)->inLightMode());

    $page->script(RECORD_FLAG_BODIES_JS);

    $page->click(flagField('tags').' [data-slot="oriel-repeater-item"] >> nth=2 >> [data-oriel-repeater-move="up"]')
        ->click(flagField('costs').' [data-slot="oriel-repeater-item"] >> nth=0 >> [data-oriel-repeater-move="down"]')
        ->click('form >> text="Save"');

    $page->assertScript('window.__orielBodies.length > 0', true);

    $submitted = collect($page->script('window.__orielBodies'))
        ->map(fn (string $body): mixed => json_decode($body, true))
        ->first(fn (mixed $decoded): bool => is_array($decoded) && array_key_exists('tags', $decoded));

    expect($submitted['tags'])->toBe(['alpha', 'gamma', 'beta'])
        ->and(array_column($submitted['costs'], 'item'))->toBe(['Catering', 'Venue'])
        // The roster was untouched, so it goes back as it came.
        ->and(array_column($submitted['roster'], 'name'))->toBe(['Ada', 'Grace', 'Linus']);
});

it('locks every reorder control on a disabled field', function () {
    $page = withoutMotion(visit(FLAGS_PAGE)->inLightMode());

    $archived = flagField('archived');

    $page->assertScript(
        'Array.from(document.querySelectorAll(\''.$archived.' [data-oriel-repeater-grip], '.$archived.' [data-oriel-repeater-move]\')).every(function (button) { return button.disabled; })',
        true,
    );

    // Positive control: the same controls are live on the agenda.
    $page->assertScript('document.querySelector(\''.flagField('agenda').' [data-oriel-repeater-grip]\').disabled', false);

    // The disabled grip cannot be focused, so the arrow keys have nothing to move.
    expect($page->script(rowValues('archived')))->toBe(['Draft', 'Review']);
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

it('saves the order the buttons made on the locked page', function () {
    $project = lockedTasksProject();

    $page = withoutMotion(visit('/oriel-locked-tasks')->inLightMode());

    $page->assertMissing('[data-slot="oriel-repeater-add"]')
        ->assertMissing('[aria-label^="Remove item"]')
        ->click(flagField('tasks').' [data-slot="oriel-repeater-item"] >> nth=0 >> [data-oriel-repeater-move="down"]')
        ->click('form >> text="Save order"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    expect($project->tasks()->orderBy('position')->pluck('title')->all())->toBe(['Beta', 'Alpha', 'Gamma']);
});

it('refuses a request that adds a task on the locked page, writing nothing', function () {
    $project = lockedTasksProject();

    $page = withoutMotion(visit('/oriel-locked-tasks')->inLightMode());

    $keys = $project->tasks()->orderBy('position')->pluck('id')->all();

    // The page has no control that could produce this, so the request is made by hand, through
    // the same route the form posts to.
    $status = $page->script(sprintf(<<<'JS'
        fetch('/oriel-locked-tasks', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ tasks: [%s, { title: 'Smuggled in' }] }),
        }).then(function (response) { return response.json().then(function (body) { return [response.status, body.errors.tasks[0]]; }); })
    JS, implode(', ', array_map(
        fn (int $key, string $title): string => sprintf('{ __key: %d, title: %s }', $key, json_encode($title)),
        $keys,
        ['Alpha', 'Beta', 'Gamma'],
    ))));

    expect($status)->toBe([422, 'Items cannot be added to this list.'])
        ->and($project->tasks()->count())->toBe(3);
});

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
