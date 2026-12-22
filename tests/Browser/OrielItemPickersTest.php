<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;

// A picker and a dependent search in each row of a repeater inside an action modal: the row added
// in the browser draws its picker's table and searches its own project's tasks, both by requests
// carrying the reader's CSRF token. The prefix keeps this file's constants apart.

const ITP_PROBE_JS = <<<'JS'
    window.__itp = [];
    if (!window.__itpProbe) {
        window.__itpProbe = true;
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) {
            this.__itp = { method: String(method).toUpperCase(), url: String(url) };
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__itp && this.__itp.method === 'POST') {
                window.__itp.push({ url: this.__itp.url, body: typeof body === 'string' ? body : null });
            }
            return send.apply(this, arguments);
        };
    }
JS;

const ITP_PICKER = '[data-oriel-table-select-modal]';

it('picks a project per row and searches only that project\'s tasks, in a row added in the browser', function () {
    $alpha = Project::factory()->create(['name' => 'Alpha']);
    $beta = Project::factory()->create(['name' => 'Beta']);
    Task::factory()->create(['project_id' => $alpha->id, 'title' => 'Paint alpha']);
    Task::factory()->create(['project_id' => $beta->id, 'title' => 'Paint beta']);

    $page = withoutMotion(visit('/oriel-table-select')->inLightMode());
    $page->script(ITP_PROBE_JS);

    $row = fn (int $index): string => '[role="dialog"] [data-slot="oriel-repeater-item"] >> nth='.$index;
    $pick = function (int $index, string $name) use ($page): void {
        $page->click('[data-oriel-table-select="work.'.$index.'.project_id"] [data-oriel-table-select-trigger]')
            ->assertSeeIn(ITP_PICKER, $name)
            ->click(ITP_PICKER.' tr:has-text("'.$name.'") [data-slot="table-select-row"]')
            ->click(ITP_PICKER.' [data-oriel-table-select-submit]')
            ->assertMissing(ITP_PICKER)
            ->assertSeeIn('[data-oriel-table-select="work.'.$index.'.project_id"]', $name);
    };

    $page->click('Plan work')->assertVisible('[role="dialog"]:has-text("Plan work")');
    $pick(0, 'Alpha');
    $page->click('[role="dialog"] [data-slot="oriel-repeater-add"]');
    $pick(1, 'Beta');

    $page->click($row(1).' >> input[role="combobox"]')
        ->type($row(1).' >> input[role="combobox"]', 'Paint')
        ->assertVisible('[data-oriel-select-option]:has-text("Paint beta")')
        ->assertMissing('[data-oriel-select-option]:has-text("Paint alpha")')
        ->click('[data-oriel-select-option]:has-text("Paint beta")')
        ->assertNoAccessibilityIssues()
        ->click('[role="dialog"] button:has-text("Plan") >> nth=-1')
        ->assertSee('Planned 2 rows')
        ->assertNoJavaScriptErrors();

    $search = collect($page->script('window.__itp'))->last(fn (array $request): bool => str_contains($request['url'], '/_oriel/options/'));

    expect($search)->not->toBeNull()
        ->and(json_decode($search['body'], true))->toMatchArray(['path' => 'work.1.task_id', 'search' => 'Paint']);
});
