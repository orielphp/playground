<?php

declare(strict_types=1);

use App\Models\Label;
use App\Models\Project;
use App\Models\Task;

// A relation manager on a nested child: the labels of a work item, managed from the work item's own
// Edit page. The client must post to the nested URL, under the project the page belongs to.

const WORK_ITEM_LABELS_CARD = '[data-slot="card"]:has-text("Labels")';

const WORK_ITEM_LABELS_REQUESTS_JS = <<<'JS'
    window.__workItemLabelRequests = [];

    if (!window.__workItemLabelHooked) {
        window.__workItemLabelHooked = true;
        const open = XMLHttpRequest.prototype.open;
        XMLHttpRequest.prototype.open = function (method, url) {
            window.__workItemLabelRequests.push(method + ' ' + url);
            return open.apply(this, arguments);
        };
        const send = window.fetch;
        window.fetch = function (input, init) {
            window.__workItemLabelRequests.push(((init && init.method) || 'GET') + ' ' + (typeof input === 'string' ? input : input.url));
            return send.apply(this, arguments);
        };
    }
JS;

function workItemWithLabels(): array
{
    $apollo = Project::factory()->create(['name' => 'Apollo']);
    $task = Task::factory()->create(['project_id' => $apollo->id, 'title' => 'Calibrate sensors', 'done' => false, 'due_date' => null]);
    $backend = Label::create(['name' => 'Backend']);
    Label::create(['name' => 'Research']);
    $task->labels()->attach($backend->id, ['note' => 'Core work']);

    return [$apollo, $task];
}

foreach (['light' => 'inLightMode', 'dark' => 'inDarkMode'] as $label => $mode) {
    it("draws a nested work item's labels on its edit page and passes axe in {$label} mode", function () use ($mode) {
        [$apollo, $task] = workItemWithLabels();

        withoutMotion(visit("/oriel-projects/{$apollo->id}/work-items/{$task->id}/edit")->{$mode}())
            ->assertSee('Backend')
            ->assertSee('Core work')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    });

    it("passes axe with the attach modal open on a nested owner in {$label} mode", function () use ($mode) {
        [$apollo, $task] = workItemWithLabels();

        withoutMotion(visit("/oriel-projects/{$apollo->id}/work-items/{$task->id}/edit")->{$mode}())
            ->click(WORK_ITEM_LABELS_CARD.' >> text="Attach"')
            ->assertVisible('[data-slot="dialog-content"]')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    });
}

it('attaches a label through the nested URL and writes the pivot note', function () {
    [$apollo, $task] = workItemWithLabels();

    $page = withoutMotion(visit("/oriel-projects/{$apollo->id}/work-items/{$task->id}/edit")->inLightMode());
    $page->script(WORK_ITEM_LABELS_REQUESTS_JS);

    $page->click(WORK_ITEM_LABELS_CARD.' >> text="Attach"')
        ->assertVisible('[data-slot="dialog-content"]')
        ->click('[data-oriel-select="recordId"] input')
        ->click('[data-oriel-select-listbox] >> text="Research"')
        ->fill('[data-slot="dialog-content"] [placeholder="Why this label applies"]', 'Needs study')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertSee('Needs study')
        ->assertNoJavaScriptErrors();

    $requests = $page->script('window.__workItemLabelRequests')[0];

    expect(collect($requests)->contains(fn (string $r): bool => str_contains($r, "/oriel-projects/{$apollo->id}/work-items/{$task->id}/labels/attach")))->toBeTrue()
        ->and($task->labels()->where('name', 'Research')->first()?->pivot->note)->toBe('Needs study');
});

it('detaches a label through the nested URL', function () {
    [$apollo, $task] = workItemWithLabels();

    $page = withoutMotion(visit("/oriel-projects/{$apollo->id}/work-items/{$task->id}/edit")->inLightMode());
    $page->script(WORK_ITEM_LABELS_REQUESTS_JS);

    $page->click(WORK_ITEM_LABELS_CARD.' >> [data-slot="table-body"] tr:first-child >> text="Detach"')
        ->assertVisible('[data-slot="alert-dialog-content"]')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertDontSee('Core work')
        ->assertNoJavaScriptErrors();

    $requests = $page->script('window.__workItemLabelRequests')[0];

    expect(collect($requests)->contains(fn (string $r): bool => str_contains($r, "/oriel-projects/{$apollo->id}/work-items/{$task->id}/labels/") && str_contains($r, '/detach')))->toBeTrue()
        ->and($task->labels()->count())->toBe(0);
});
