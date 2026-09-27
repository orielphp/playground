<?php

declare(strict_types=1);

use App\Models\Label;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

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

// ---- the sync fields: a multiple picker, a multiple select, a relationship checkbox list ----

const MTS_BODIES_JS = <<<'JS'
    window.__mtsBodies = [];
    if (!window.__mtsBodiesProbe) {
        window.__mtsBodiesProbe = true;
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) {
            this.__mtsCall = { method: String(method).toUpperCase(), url: String(url) };
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__mtsCall && this.__mtsCall.method === 'POST') {
                window.__mtsBodies.push({ url: this.__mtsCall.url, body: typeof body === 'string' ? body : null });
            }
            return send.apply(this, arguments);
        };
    }
JS;

const MTS_COLLABORATORS = '[data-oriel-table-select="collaborators"]';
const MTS_LABELS_LIST = '[role="group"][aria-labelledby]:has([data-slot="checkbox-list-option"])';

/**
 * The picker seed, plus the second project's one collaborator and one label, the task's one label,
 * and five labels in all so the list flows into a second column.
 *
 * @return array{0: Task, 1: Project, 2: list<Label>, 3: User, 4: User}
 */
function mtsSyncBrowserSeed(): array
{
    [$task, , $other] = mtsBrowserSeed();
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $alan = User::factory()->create(['name' => 'Alan Turing']);
    $labels = array_map(fn (string $name): Label => Label::create(['name' => $name]), ['Backend', 'Design', 'Frontend', 'Research', 'Urgent']);

    $other->collaborators()->attach($ada->id, ['role' => 'editor']);
    $other->labels()->attach($labels[0]->id);
    $task->labels()->attach($labels[1]->id);

    return [$task, $other, $labels, $ada, $alan];
}

function mtsOpenCollaborators(mixed $page): mixed
{
    return $page->click(MTS_COLLABORATORS.' [data-oriel-table-select-trigger]')
        ->assertVisible(MTS_MODAL)
        ->assertSeeIn(MTS_MODAL, 'Alan Turing');
}

it('picks many collaborators at once, badges each, and the form syncs them with their pivot role', function () {
    [, $project, , $ada, $alan] = mtsSyncBrowserSeed();

    $page = withoutMotion(visit('/oriel-table-select')->inLightMode());
    $page->script(MTS_BODIES_JS);

    $page->assertSeeIn(MTS_COLLABORATORS, 'Ada Lovelace');

    mtsOpenCollaborators($page)
        ->assertScript('[...document.querySelectorAll(\'[data-oriel-table-select-modal] tbody tr\')].find((row) => row.textContent.includes("Ada Lovelace")).querySelector(\'[data-slot="table-select-row"]\').getAttribute("data-state")', 'checked')
        ->click(MTS_MODAL.' tr:has-text("Alan Turing") [data-slot="table-select-row"]')
        ->click(MTS_MODAL.' [data-oriel-table-select-submit]')
        ->assertMissing(MTS_MODAL);

    expect($page->script('[...document.querySelectorAll(\'[data-oriel-table-select="collaborators"] [data-slot="badge"]\')].map((b) => b.textContent.trim())'))->toBe(['Ada Lovelace', 'Alan Turing']);

    $page->click('form >> text="Save project"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    $post = collect($page->script('window.__mtsBodies'))->first(fn (array $call): bool => str_contains($call['url'], '/oriel-table-select/project'));

    expect(json_decode((string) $post['body'], true)['collaborators'])->toBe([$ada->id, (string) $alan->id])
        ->and(DB::table('project_user')->where('project_id', $project->id)->orderBy('user_id')->pluck('role', 'user_id')->all())->toBe([$ada->id => 'viewer', $alan->id => 'viewer']);
});

// Only the positives: capped at six over more users, the table would not offer select-all-matching
// anyway, so its absence here proves nothing. The renderer's unit suite pins that suppression on an
// uncapped picker beside the same table outside one.
it('offers the select-page checkbox and the selection count in a multiple picker', function () {
    mtsSyncBrowserSeed();

    $page = withoutMotion(visit('/oriel-table-select')->inLightMode());

    mtsOpenCollaborators($page)
        ->assertVisible(MTS_MODAL.' [data-slot="table-selection"]')
        ->assertVisible(MTS_MODAL.' [data-slot="table-select-page"]')
        ->assertNoJavaScriptErrors();
});

it('syncs the task\'s labels through its multiple select', function () {
    [$task, , $labels] = mtsSyncBrowserSeed();

    $page = withoutMotion(visit('/oriel-table-select')->inLightMode());

    $page->click('[data-oriel-select="labels"] input')
        ->click('[role="option"]:has-text("Frontend") >> nth=0')
        ->keys('[data-oriel-select="labels"] input', 'Escape')
        ->assertMissing('[role="option"]:has-text("Frontend")')
        ->click('form >> text="Save task"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    expect($task->labels()->orderBy('labels.id')->pluck('labels.id')->all())->toBe([$labels[1]->id, $labels[2]->id]);
});

it('lays the labels list out down each column, describes each label, and syncs the ticks', function () {
    [, $project, $labels] = mtsSyncBrowserSeed();

    $page = withoutMotion(visit('/oriel-table-select')->inLightMode());

    // Column-major: Backend, Design and Frontend down the first column, Research and Urgent the
    // second, read off where each option paints.
    $boxes = $page->script('[...document.querySelectorAll(\''.MTS_LABELS_LIST.' [data-slot="checkbox-list-option"]\')].map((o) => { const r = o.getBoundingClientRect(); return [Math.round(r.left), Math.round(r.top)]; })');

    expect($boxes[1][0])->toBe($boxes[0][0])
        ->and($boxes[1][1])->toBeGreaterThan($boxes[0][1])
        ->and($boxes[2][0])->toBe($boxes[0][0])
        ->and($boxes[3][0])->toBeGreaterThan($boxes[0][0])
        ->and($boxes[3][1])->toBe($boxes[0][1]);

    expect($page->script('[...document.querySelectorAll(\''.MTS_LABELS_LIST.' [data-slot="field-description"]\')].map((d) => d.textContent.trim())'))->toBe(['Used once', 'Used once', 'Not used yet', 'Not used yet', 'Not used yet']);

    $page->assertScript('document.getElementById(document.querySelector(\''.MTS_LABELS_LIST.' [role="checkbox"][aria-describedby]\').getAttribute("aria-describedby")).textContent.trim()', 'Used once');

    $page->click(MTS_LABELS_LIST.' >> text="Backend"')
        ->click(MTS_LABELS_LIST.' >> text="Research"')
        ->click('form >> text="Save project"')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertNoJavaScriptErrors();

    expect($project->labels()->pluck('labels.id')->all())->toBe([$labels[3]->id]);
});

it('passes axe with the sync fields collapsed and the multiple picker open, in light mode', function () {
    mtsSyncBrowserSeed();

    $page = withoutMotion(visit('/oriel-table-select')->inLightMode());

    $page->assertNoAccessibilityIssues();

    mtsOpenCollaborators($page)
        ->click(MTS_MODAL.' tr:has-text("Alan Turing") [data-slot="table-select-row"]')
        ->assertVisible(MTS_MODAL.' [data-slot="table-selection"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('passes axe with the sync fields collapsed and the multiple picker open, in dark mode', function () {
    mtsSyncBrowserSeed();

    $page = withoutMotion(visit('/oriel-table-select')->inDarkMode());

    $page->assertNoAccessibilityIssues();

    mtsOpenCollaborators($page)
        ->click(MTS_MODAL.' tr:has-text("Alan Turing") [data-slot="table-select-row"]')
        ->assertVisible(MTS_MODAL.' [data-slot="table-selection"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
