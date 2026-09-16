<?php

declare(strict_types=1);

use App\Models\Project;
use App\Resources\ProjectResource;

/**
 * ADR-0080 end to end through the real routes: the two single-record endpoints,
 * the three bulk ones, the resolution override that makes a trashed record
 * openable at all, and the per-record row-action visibility the table serializes.
 */
function trashedProject(string $name = 'Retired'): Project
{
    $project = Project::factory()->create(['name' => $name]);
    $project->delete();

    return $project;
}

// --- The single-record endpoints ----------------------------------------

it('restores a trashed project and flashes Restored', function () {
    $project = trashedProject();

    $response = $this->put("/oriel-projects/{$project->id}/restore");

    $response->assertRedirect('/oriel-projects');
    $response->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Restored');

    expect(Project::query()->find($project->id))->not->toBeNull();
});

it('force deletes a trashed project, leaving no row at all', function () {
    $project = trashedProject();

    $response = $this->delete("/oriel-projects/{$project->id}/force");

    $response->assertRedirect('/oriel-projects');
    $response->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Deleted permanently');

    // The difference from destroy(), asserted rather than assumed: destroy
    // leaves the row and this does not.
    expect(Project::query()->withTrashed()->find($project->id))->toBeNull();
});

// --- D2: the resolution override ----------------------------------------

it('opens a trashed project, which is the whole of what the resolution override buys', function () {
    $project = trashedProject('Mothballed');

    // The positive control is the live sibling: BOTH resolve, so this passes
    // for the right reason rather than because every edit page happens to 200.
    $live = Project::factory()->create(['name' => 'Running']);

    $this->get("/oriel-projects/{$project->id}/edit")->assertOk();
    $this->get("/oriel-projects/{$live->id}/edit")->assertOk();
});

it('still 404s a key that never existed, so the override widened only the trash', function () {
    $this->get('/oriel-projects/999999/edit')->assertNotFound();
});

// --- The table's own scoping and the per-record keys ---------------------

it('hides a trashed project from the default list and shows it under the filter', function () {
    $live = Project::factory()->create(['name' => 'Running']);
    $trashed = trashedProject('Mothballed');

    $names = static function (string $query) use (&$names): array {
        $rows = ProjectResource::getTable()->toNode()['props']['rows'];

        return array_column($rows, 'name');
    };

    $this->get('/oriel-projects');
    expect($names(''))->toContain('Running')->not->toContain('Mothballed');

    $this->get('/oriel-projects?filter[trashed][value]=0');
    expect($names(''))->toContain('Mothballed')->not->toContain('Running');

    $this->get('/oriel-projects?filter[trashed][value]=1');
    expect($names(''))->toContain('Running')->toContain('Mothballed');

    expect([$live->name, $trashed->name])->toBe(['Running', 'Mothballed']);
});

it('names the trash-only actions on a live row and delete on a trashed one', function () {
    Project::factory()->create(['name' => 'Running']);
    trashedProject('Mothballed');

    $this->get('/oriel-projects?filter[trashed][value]=1');

    $rows = collect(ProjectResource::getTable()->toNode()['props']['rows'])->keyBy('name');

    expect($rows['Running']['_hiddenActions'])->toBe(['restore', 'forceDelete'])
        ->and($rows['Mothballed']['_hiddenActions'])->toBe(['delete']);
});

// --- D3: the bulk twins and the processing report ------------------------
//
// EACH REQUEST BELOW USES THE VERB ITS ACTION DECLARES, not the verb its route
// happens to accept, and that distinction is not pedantry: it is the whole
// reason these twins shipped dead on 2026-09-14 and nobody noticed for two
// days. `RestoreBulkAction` declares `put` and both delete twins declare
// `delete`; the routes were registered as POST; these tests posted; so the one
// layer that could have caught the mismatch was written in a way that could
// not. Corrected 2026-09-16 along with the routes, and pinned structurally by
// tests/Feature/OrielToolbarActionRoutesTest.php, which resolves each action's
// OWN declared method and url through the router rather than trusting a test
// to have picked the right one.

it('restores a selection and reports how many it processed', function () {
    $first = trashedProject('One');
    $second = trashedProject('Two');

    // The filter state rides the URL, exactly as it does on the button the
    // reader clicks: without it selectedKeys() re-resolves against the default
    // live-only query and nothing survives. That is the interplay this feature
    // surfaced, so it is asserted rather than worked around.
    $response = $this->put('/oriel-projects/bulk-restore?filter[trashed][value]=0', [
        'mode' => 'explicit',
        'records' => [(string) $first->id, (string) $second->id],
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Processed 2 records' && $n[0]['status'] === 'success');

    expect(Project::query()->count())->toBe(2);
});

it('announces a partial bulk outcome as partial rather than as success', function () {
    $trashed = trashedProject('One');
    $live = Project::factory()->create(['name' => 'Two']);

    // A MIXED selection under the with-trashed filter: one project can be
    // restored and one cannot, because it was never deleted. Without the report
    // this handler would flash a bare success over a half-done operation, which
    // is the defect v5's own count exists to prevent.
    //
    // A key with no row behind it cannot be used to manufacture this: it is
    // dropped by selectedKeys() before the handler sees it (the test below),
    // so a real per-record failure has to be one the OPERATION refuses.
    $response = $this->put('/oriel-projects/bulk-restore?filter[trashed][value]=1', [
        'mode' => 'explicit',
        'records' => [(string) $trashed->id, (string) $live->id],
    ]);

    $response->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Processed 1 of 2 records' && $n[0]['status'] === 'warning');
});

it('drops a key with no row behind it before the handler counts it', function () {
    $trashed = trashedProject('One');

    // The companion to the partial case above, and the reason it is written the
    // way it is: existence is one of the gates selectedKeys() applies, so a
    // forged key never reaches the operation and the report describes the
    // surviving selection rather than the claimed one.
    $this->put('/oriel-projects/bulk-restore?filter[trashed][value]=0', [
        'mode' => 'explicit',
        'records' => [(string) $trashed->id, '999999'],
    ])->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Processed 1 records' && $n[0]['status'] === 'success');
});

it('force deletes a selection, leaving no rows', function () {
    $first = trashedProject('One');
    $second = trashedProject('Two');

    $this->delete('/oriel-projects/bulk-force-delete?filter[trashed][value]=0', [
        'mode' => 'explicit',
        'records' => [(string) $first->id, (string) $second->id],
    ])->assertRedirect();

    expect(Project::query()->withTrashed()->count())->toBe(0);
});

it('soft deletes a selection through the bulk delete twin', function () {
    $first = Project::factory()->create(['name' => 'One']);
    $second = Project::factory()->create(['name' => 'Two']);

    $this->delete('/oriel-projects/bulk-delete', [
        'mode' => 'explicit',
        'records' => [(string) $first->id, (string) $second->id],
    ])->assertRedirect();

    expect(Project::query()->count())->toBe(0)
        ->and(Project::query()->withTrashed()->count())->toBe(2);
});

it('resolves NOTHING when the bulk post carries no filter state, which is why the url does', function () {
    $trashed = trashedProject('One');

    // The negative control for bulkUrl(). Posting without the state the
    // selection was made under re-resolves against the default live-only query,
    // so the trashed key does not survive and the operation reports nought of
    // nought rather than restoring anything.
    $this->put('/oriel-projects/bulk-restore', [
        'mode' => 'explicit',
        'records' => [(string) $trashed->id],
    ])->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Processed 0 records');

    expect(Project::query()->find($trashed->id))->toBeNull();
});
