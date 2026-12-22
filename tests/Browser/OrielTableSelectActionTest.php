<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

// A modal table select inside an action's modal: the picker's slide-over opens over the action's
// dialog, its table loads and pages by its own requests, a pick fills the field the action submits,
// Escape closes the top layer only, and focus returns to the picker's trigger. Run on the default
// overlays path (the body) and on ?overlays=wrapper. The prefix keeps this file's constants apart
// from every other suite's.

const MTA_PROBE_JS = <<<'JS'
    window.__mta = [];
    if (!window.__mtaProbe) {
        window.__mtaProbe = true;
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) {
            this.__mta = { method: String(method).toUpperCase(), url: String(url) };
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__mta && this.__mta.method === 'POST') {
                window.__mta.push({ url: this.__mta.url, body: typeof body === 'string' ? body : null });
            }
            return send.apply(this, arguments);
        };
    }
JS;

const MTA_TRIGGER = '[data-oriel-table-select="assigned_project_id"] [data-oriel-table-select-trigger]';
const MTA_PICKER = '[data-oriel-table-select-modal]';
const MTA_FOCUS_JS = '(() => { const a = document.activeElement; return a ? a.hasAttribute("data-oriel-table-select-trigger") : false; })()';

/**
 * The page's own task and second project, then seven more, so the picker pages at five.
 *
 * @return list<Project>
 */
function mtaSeed(): array
{
    $owner = User::factory()->create(['name' => 'Grace Hopper']);
    $home = Project::factory()->create(['name' => 'Home base', 'status' => 'active', 'owner_id' => $owner->id]);
    Task::factory()->create(['project_id' => $home->id, 'title' => 'Move me']);
    $projects = [Project::factory()->create(['name' => 'Elsewhere', 'status' => 'planned', 'owner_id' => $owner->id])];

    foreach (['Atlas', 'Beacon', 'Comet', 'Delta', 'Falcon'] as $name) {
        $projects[] = Project::factory()->create(['name' => $name, 'status' => 'active']);
    }

    return $projects;
}

function mtaOpenBoth(mixed $page): mixed
{
    return $page->click('Assign a project')
        ->assertVisible('[role="dialog"]:has-text("Assign a project")')
        ->click(MTA_TRIGGER)
        ->assertVisible(MTA_PICKER)
        ->assertSeeIn(MTA_PICKER, 'Elsewhere');
}

it('picks a project in the picker over an action modal, and the action submits the chosen key', function (string $url) {
    $projects = mtaSeed();
    $elsewhere = $projects[0];

    $page = withoutMotion(visit($url)->inLightMode());
    $page->script(MTA_PROBE_JS);

    mtaOpenBoth($page)
        ->click(MTA_PICKER.' tr:has-text("Elsewhere") [data-slot="table-select-row"]')
        ->click(MTA_PICKER.' [data-oriel-table-select-submit]')
        ->assertMissing(MTA_PICKER)
        ->assertSeeIn('[data-oriel-table-select="assigned_project_id"]', 'Elsewhere')
        ->assertNoJavaScriptErrors();

    expect($page->script(MTA_FOCUS_JS))->toBeTrue('focus returns to the picker trigger');

    $page->click('[role="dialog"] button:has-text("Assign")')->assertNoJavaScriptErrors();

    $call = collect($page->script('window.__mta'))->first(fn (array $request): bool => str_contains($request['url'], '/_oriel/call/assign-project'));

    expect($call)->not->toBeNull()
        ->and($call['body'])->toContain((string) $elsewhere->id);
})->with(['the default overlays path' => '/oriel-table-select', 'the wrapper overlays path' => '/oriel-table-select?overlays=wrapper']);

it('searches and pages the picker\'s table inside the action modal, without closing the action', function () {
    mtaSeed();

    $page = withoutMotion(visit('/oriel-table-select')->inLightMode());

    mtaOpenBoth($page)
        ->type(MTA_PICKER.' [data-slot="table-search"] input', 'Else')
        ->assertDontSeeIn(MTA_PICKER, 'Atlas')
        ->assertSeeIn(MTA_PICKER, 'Elsewhere')
        ->assertVisible('[role="dialog"]:has-text("Assign a project")')
        ->assertNoJavaScriptErrors();
});

it('closes the picker on Escape and the action modal on the next', function () {
    mtaSeed();

    $page = withoutMotion(visit('/oriel-table-select')->inLightMode());

    mtaOpenBoth($page)->keys(MTA_PICKER, 'Escape')->assertMissing(MTA_PICKER)->assertVisible('[role="dialog"]:has-text("Assign a project")');

    expect($page->script(MTA_FOCUS_JS))->toBeTrue('focus returns to the picker trigger');

    $page->keys('[role="dialog"]', 'Escape')->assertMissing('[role="dialog"]');
});

it('passes axe with the picker stacked over the action modal, in both modes', function (string $mode) {
    mtaSeed();

    $page = withoutMotion(visit('/oriel-table-select')->{$mode}());

    mtaOpenBoth($page)->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);
