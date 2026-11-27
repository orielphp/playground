<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;

/**
 * A relation manager over a soft deleting model, as a reader uses it: the trashed filter, the
 * per-row Restore and Force delete, and their bulk twins, all through the manager's own routes.
 *
 * Every assertion that something is absent sits beside its positive control, and the bulk test
 * asserts the request the client makes, since the server would answer the same either way when the
 * trashed filter's state never arrived.
 */
const OWNED_ROW = '[data-slot="table-body"] tr';
const OWNED_TRASH = '?owned-projects[filter][trashed][value]=0';

/** @return array{owner: User, mine: Project, mineTwo: Project, theirs: Project} */
function ownedBrowserSeed(): array
{
    $owner = User::factory()->create(['name' => 'Olga Owner']);
    $other = User::factory()->create(['name' => 'Otto Other']);

    $trashed = static function (User $user, string $name): Project {
        $project = Project::factory()->create(['name' => $name, 'owner_id' => $user->id, 'status' => 'planned']);
        $project->delete();

        return $project;
    };

    Project::factory()->create(['name' => 'Olga live project', 'owner_id' => $owner->id, 'status' => 'active']);

    return [
        'owner' => $owner,
        'mine' => $trashed($owner, 'Olga shelved one'),
        'mineTwo' => $trashed($owner, 'Olga shelved two'),
        'theirs' => $trashed($other, 'Otto shelved project'),
    ];
}

function ownedRequestsCarrying(string $fragment): string
{
    $needle = json_encode($fragment);

    return <<<JS
    (function () {
        var hits = window.performance.getEntriesByType('resource').filter(function (e) {
            return (e.initiatorType === 'fetch' || e.initiatorType === 'xmlhttprequest')
                && decodeURIComponent(e.name).indexOf({$needle}) !== -1;
        });

        return hits.length > 0 ? 'yes' : 'no';
    })()
    JS;
}

it('lists the owner\'s live projects by default and their trashed ones, and only theirs, behind the filter', function () {
    $seed = ownedBrowserSeed();

    visit("/oriel-owned-projects/{$seed['owner']->id}")
        ->inLightMode()
        ->assertSee('Olga live project')
        ->assertDontSee('Olga shelved one')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    visit("/oriel-owned-projects/{$seed['owner']->id}".OWNED_TRASH)
        ->inLightMode()
        ->assertSee('Olga shelved one')
        ->assertSee('Olga shelved two')
        ->assertDontSee('Otto shelved project')
        ->assertDontSee('Olga live project')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('offers Restore and Force delete on a trashed row and Delete on a live one', function () {
    $seed = ownedBrowserSeed();

    $page = visit("/oriel-owned-projects/{$seed['owner']->id}?owned-projects[filter][trashed][value]=1")
        ->inLightMode()
        ->assertSee('Olga live project')
        ->assertSee('Olga shelved one');

    expect($page->text(OWNED_ROW.':has-text("Olga shelved one")'))->toContain('Restore')->toContain('Force delete')
        ->and($page->text(OWNED_ROW.':has-text("Olga live project")'))->toContain('Delete')->not->toContain('Restore')->not->toContain('Force delete');
});

it('restores a trashed project through its row action, and not another owner\'s', function () {
    $seed = ownedBrowserSeed();

    withoutMotion(visit("/oriel-owned-projects/{$seed['owner']->id}".OWNED_TRASH)->inLightMode())
        ->click(OWNED_ROW.':has-text("Olga shelved one") >> text=Restore')
        ->assertSee('Restore project')
        ->assertSee('Are you sure you would like to do this?')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Restored')
        ->assertSee('Olga shelved one')
        ->assertNoJavaScriptErrors();

    expect(Project::query()->where('name', 'Olga shelved one')->exists())->toBeTrue()
        ->and(Project::query()->where('name', 'Olga shelved two')->exists())->toBeFalse()
        ->and(Project::query()->where('name', 'Otto shelved project')->exists())->toBeFalse();
});

it('force deletes a trashed project through its row action', function () {
    $seed = ownedBrowserSeed();

    withoutMotion(visit("/oriel-owned-projects/{$seed['owner']->id}".OWNED_TRASH)->inLightMode())
        ->click(OWNED_ROW.':has-text("Olga shelved one") >> text="Force delete"')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Deleted permanently')
        ->assertNoJavaScriptErrors();

    expect(Project::withTrashed()->where('name', 'Olga shelved one')->exists())->toBeFalse()
        ->and(Project::withTrashed()->where('name', 'Olga shelved two')->exists())->toBeTrue();
});

it('restores the selection through the bulk action with the reader\'s filter state on the request', function () {
    $seed = ownedBrowserSeed();

    withoutMotion(visit("/oriel-owned-projects/{$seed['owner']->id}".OWNED_TRASH)->inLightMode())
        ->assertSee('Olga shelved one')
        ->assertScript(ownedRequestsCarrying('bulk-restore'), 'no')
        ->click('[data-slot="table-select-page"]')
        ->assertSeeIn('[data-slot="table-selection-count"]', '2 selected')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Restore selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Processed 2 records')
        ->assertScript(ownedRequestsCarrying('bulk-restore?owned-projects[filter][trashed][value]=0'), 'yes')
        ->assertScript(ownedRequestsCarrying('0?'), 'no')
        ->assertNoJavaScriptErrors();

    expect(Project::query()->whereIn('name', ['Olga shelved one', 'Olga shelved two'])->count())->toBe(2)
        ->and(Project::query()->where('name', 'Otto shelved project')->exists())->toBeFalse();
});

it('force deletes the selection through the bulk action', function () {
    $seed = ownedBrowserSeed();

    withoutMotion(visit("/oriel-owned-projects/{$seed['owner']->id}".OWNED_TRASH)->inLightMode())
        ->click('[data-slot="table-select-page"]')
        ->click('[data-slot="table-bulk-actions"]')
        ->click('Force delete selected')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Processed 2 records')
        ->assertNoJavaScriptErrors();

    expect(Project::withTrashed()->whereIn('name', ['Olga shelved one', 'Olga shelved two'])->count())->toBe(0)
        ->and(Project::withTrashed()->where('name', 'Otto shelved project')->exists())->toBeTrue();
});

it('scans clean in dark mode with the trashed rows and their actions on screen', function () {
    $seed = ownedBrowserSeed();

    visit("/oriel-owned-projects/{$seed['owner']->id}?owned-projects[filter][trashed][value]=1")
        ->inDarkMode()
        ->assertSee('Olga live project')
        ->assertSee('Olga shelved one')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
