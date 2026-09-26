<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

// The modal table select on its demo page. The table loads when the slide-over opens and every
// state visit keeps the address bar still, both things the CLIENT does, so the assertions read the
// requests the page sends through the MTS_ probe as well as what it draws. The prefix keeps this
// file's constant apart from every other suite's, since Pest browser constants share one namespace.

const MTS_PROBE_JS = <<<'JS'
    window.__mts = [];
    if (!window.__mtsProbe) {
        window.__mtsProbe = true;
        const open = XMLHttpRequest.prototype.open;
        const setHeader = XMLHttpRequest.prototype.setRequestHeader;
        XMLHttpRequest.prototype.open = function (method, url) {
            this.__mts = { method: String(method).toUpperCase(), url: String(url), loaded: null };
            window.__mts.push(this.__mts);
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
            if (this.__mts && String(name).toLowerCase() === 'x-oriel-loaded') this.__mts.loaded = value;
            return setHeader.call(this, name, value);
        };
    }
JS;

const MTS_PICKER = '[data-oriel-table-select="project_id"]';
const MTS_MODAL = '[data-oriel-table-select-modal]';

/**
 * Seven projects, so the picker pages at five, and the task the page edits, which is the first by
 * id and so created first.
 *
 * @return array{0: Task, 1: Project, 2: Project}
 */
function mtsBrowserSeed(): array
{
    $owner = User::factory()->create(['name' => 'Grace Hopper']);
    $home = Project::factory()->create(['name' => 'Home base', 'status' => 'active', 'owner_id' => $owner->id]);
    $task = Task::factory()->create(['project_id' => $home->id, 'title' => 'Move me']);
    $other = Project::factory()->create(['name' => 'Elsewhere', 'status' => 'planned', 'owner_id' => $owner->id]);

    foreach (['Atlas', 'Beacon', 'Comet', 'Delta', 'Falcon'] as $name) {
        Project::factory()->create(['name' => $name, 'status' => 'active']);
    }

    return [$task, $home, $other];
}

/** @return list<array{method: string, url: string, loaded: ?string}> */
function mtsRequests(mixed $page): array
{
    return $page->script('window.__mts');
}

function mtsOpen(mixed $page): mixed
{
    return $page->click(MTS_PICKER.' [data-oriel-table-select-trigger]')
        ->assertVisible(MTS_MODAL)
        ->assertSeeIn(MTS_MODAL, 'Elsewhere');
}

it('fills the table when its slide-over opens, by the table\'s own follow-up', function () {
    mtsBrowserSeed();

    $page = withoutMotion(visit('/oriel-table-select')->inLightMode());
    $page->script(MTS_PROBE_JS);

    $page->assertSeeIn(MTS_PICKER, 'Home base');

    // The positive control for the suppression below: nothing has asked for the records yet.
    expect(collect(mtsRequests($page))->where('method', 'GET')->all())->toBe([]);

    mtsOpen($page)->assertNoJavaScriptErrors();

    $followUp = collect(mtsRequests($page))->firstWhere('method', 'GET');

    expect($followUp)->not->toBeNull()
        ->and($followUp['loaded'])->toContain('project-id-table-select');
});

it('writes the picked project into the field, and the form saves it', function () {
    [$task, , $other] = mtsBrowserSeed();

    $page = withoutMotion(visit('/oriel-table-select')->inLightMode());

    mtsOpen($page)
        ->click(MTS_MODAL.' tr:has-text("Elsewhere") [data-slot="table-select-row"]')
        ->click(MTS_MODAL.' [data-oriel-table-select-submit]')
        ->assertMissing(MTS_MODAL)
        ->assertSeeIn(MTS_PICKER, 'Elsewhere')
        ->click('form >> text="Save task"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    expect($task->fresh()?->project_id)->toBe($other->id);
});

it('keeps the value on Cancel, beside Select that changes it', function () {
    [$task, $home] = mtsBrowserSeed();

    $page = withoutMotion(visit('/oriel-table-select')->inLightMode());

    mtsOpen($page)
        ->click(MTS_MODAL.' tr:has-text("Elsewhere") [data-slot="table-select-row"]')
        ->click(MTS_MODAL.' [data-oriel-table-select-cancel]')
        ->assertMissing(MTS_MODAL)
        ->assertSeeIn(MTS_PICKER, 'Home base')
        ->assertDontSeeIn(MTS_PICKER, 'Elsewhere')
        ->assertNoJavaScriptErrors();

    expect($task->fresh()?->project_id)->toBe($home->id);
});

it('keeps one row ticked at a time, as v5\'s radio mode does', function () {
    mtsBrowserSeed();

    $page = withoutMotion(visit('/oriel-table-select')->inLightMode());

    mtsOpen($page)->click(MTS_MODAL.' tr:has-text("Elsewhere") [data-slot="table-select-row"]');

    expect($page->script('document.querySelectorAll(\'[data-oriel-table-select-modal] [data-slot="table-select-row"][data-state="checked"]\').length'))->toBe(1)
        ->and($page->script('document.querySelector(\'[data-oriel-table-select-modal] tr:has([data-state="checked"])\').textContent'))->toContain('Elsewhere');
});

it('searches and pages with its own requests, leaving the address bar and the history alone', function () {
    mtsBrowserSeed();

    $page = withoutMotion(visit('/oriel-table-select')->inLightMode());
    $page->script(MTS_PROBE_JS);

    mtsOpen($page);

    $before = $page->script('[location.href, history.length]');

    $page->type(MTS_MODAL.' [data-slot="table-search"] input', 'Else')
        ->assertDontSeeIn(MTS_MODAL, 'Atlas')
        ->assertSeeIn(MTS_MODAL, 'Elsewhere');

    $search = collect(mtsRequests($page))->last(fn (array $request): bool => $request['method'] === 'GET');

    expect(urldecode($search['url']))->toContain('project_id_table_select[search]=Else')
        ->and($page->script('[location.href, history.length]'))->toBe($before);
});

it('passes axe collapsed, open with its table loaded, and after a pick, in light mode', function () {
    mtsBrowserSeed();

    $page = withoutMotion(visit('/oriel-table-select')->inLightMode());

    $page->assertNoAccessibilityIssues();

    mtsOpen($page)->assertNoAccessibilityIssues();

    $page->click(MTS_MODAL.' tr:has-text("Elsewhere") [data-slot="table-select-row"]')
        ->click(MTS_MODAL.' [data-oriel-table-select-submit]')
        ->assertMissing(MTS_MODAL)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('passes axe collapsed, open with its table loaded, and after a pick, in dark mode', function () {
    mtsBrowserSeed();

    $page = withoutMotion(visit('/oriel-table-select')->inDarkMode());

    $page->assertNoAccessibilityIssues();

    mtsOpen($page)->assertNoAccessibilityIssues();

    $page->click(MTS_MODAL.' tr:has-text("Elsewhere") [data-slot="table-select-row"]')
        ->click(MTS_MODAL.' [data-oriel-table-select-submit]')
        ->assertMissing(MTS_MODAL)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
