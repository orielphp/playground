<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;

// A picker and a dependent search in each row of a repeater inside an action modal: the row added
// in the browser posts for its picker's table under its own stage, and searches its own project's
// tasks, both by requests carrying the reader's CSRF token. The prefix keeps this file's constants apart.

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
    $alpha = Project::factory()->create(['name' => 'Alpha', 'status' => 'active']);
    $beta = Project::factory()->create(['name' => 'Beta', 'status' => 'done']);
    Task::factory()->create(['project_id' => $alpha->id, 'title' => 'Paint alpha']);
    Task::factory()->create(['project_id' => $beta->id, 'title' => 'Paint beta']);

    $page = withoutMotion(visit('/oriel-table-select')->inLightMode());
    $page->script(ITP_PROBE_JS);

    $row = fn (int $index): string => '[role="dialog"] [data-slot="oriel-repeater-item"] >> nth='.$index;
    $stage = fn (int $index, string $label) => $page->click($row($index).' >> button[role="combobox"]')
        ->click('[role="option"]:has-text("'.$label.'")');
    $open = fn (int $index) => $page->click('[data-oriel-table-select="work.'.$index.'.project_id"] [data-oriel-table-select-trigger]');
    $pick = function (int $index, string $name, string $other) use ($page, $open): void {
        $open($index);
        $page->assertSeeIn(ITP_PICKER, $name)
            ->assertDontSeeIn(ITP_PICKER, $other)
            ->click(ITP_PICKER.' tr:has-text("'.$name.'") [data-slot="table-select-row"]')
            ->click(ITP_PICKER.' [data-oriel-table-select-submit]')
            ->assertMissing(ITP_PICKER)
            ->assertSeeIn('[data-oriel-table-select="work.'.$index.'.project_id"]', $name);
    };

    $page->click('Plan work')->assertVisible('[role="dialog"]:has-text("Plan work")');
    $stage(0, 'Active');
    // A search typed into one row's table is that row's alone.
    $open(0);
    $page->assertSeeIn(ITP_PICKER, 'Alpha')
        ->type(ITP_PICKER.' input[type="search"]', 'Zzz')
        ->assertDontSeeIn(ITP_PICKER, 'Alpha')
        ->click(ITP_PICKER.' [data-oriel-table-select-cancel]')
        ->assertMissing(ITP_PICKER);
    $page->click('[role="dialog"] [data-slot="oriel-repeater-add"]');
    $stage(1, 'Done');
    $pick(1, 'Beta', 'Alpha');
    $open(0);
    $page->assertValue(ITP_PICKER.' input[type="search"]', 'Zzz')
        ->type(ITP_PICKER.' input[type="search"]', 'Alp')
        ->assertSeeIn(ITP_PICKER, 'Alpha')
        ->assertNoAccessibilityIssues()
        ->click(ITP_PICKER.' tr:has-text("Alpha") [data-slot="table-select-row"]')
        ->click(ITP_PICKER.' [data-oriel-table-select-submit]')
        ->assertMissing(ITP_PICKER)
        ->assertSeeIn('[data-oriel-table-select="work.0.project_id"]', 'Alpha');

    $page->click($row(1).' >> input[role="combobox"]')
        ->type($row(1).' >> input[role="combobox"]', 'Paint')
        ->assertVisible('[data-oriel-select-option]:has-text("Paint beta")')
        ->assertMissing('[data-oriel-select-option]:has-text("Paint alpha")')
        ->click('[data-oriel-select-option]:has-text("Paint beta")')
        ->assertNoAccessibilityIssues()
        ->click('[role="dialog"] button:has-text("Plan") >> nth=-1')
        ->assertSee('Planned 2 rows')
        ->assertNoJavaScriptErrors();

    $posts = collect($page->script('window.__itp'))->filter(fn (array $request): bool => str_contains($request['url'], '/_oriel/options/'))
        ->map(fn (array $request): array => ['url' => $request['url'], ...json_decode($request['body'], true)]);
    $tables = $posts->filter(fn (array $post): bool => $post['table'] ?? false);

    expect($posts->last())->toMatchArray(['path' => 'work.1.task_id', 'search' => 'Paint'])
        ->and($tables->first())->toMatchArray(['path' => 'work.0.project_id'])
        ->and($tables->first()['_oriel_reactive']['state']['work'][0])->toMatchArray(['stage' => 'active'])
        ->and($tables->pluck('path')->unique()->values()->all())->toBe(['work.0.project_id', 'work.1.project_id'])
        ->and(urldecode($tables->last()['url']))->toContain('project_id_table_select[search]=Alp');
});
