<?php

use App\Http\Requests\AttachLabelRequest;
use App\Models\Label;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Resources\ProjectResource;
use App\Resources\RelationManagers\CollaboratorsRelationManager;
use App\Resources\RelationManagers\ProjectLabelsRelationManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/**
 * ADR-0047: attach/detach and pivot data over the two demos this playground
 * ships, CollaboratorsRelationManager (BelongsToMany, pivot `role`) and
 * ProjectLabelsRelationManager (MorphToMany, pivot `note`), plus a duplicates
 * regime declared inline for the tags relationship.
 *
 * Helpers carry a collab prefix because Pest loads test files independently
 * and a helper defined in a sibling file is not available here.
 */
function collabSeedProject(): Project
{
    return Project::factory()->create(['name' => 'Apollo']);
}

/** @return array<int, array<string, mixed>> */
function collabPivotRows(): array
{
    return DB::table('project_user')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all();
}

/** The rows a named region carries on a page, read the same way the tasks suite does. */
function collabRegionRows(string $url, string $region): array
{
    $captured = null;

    test()->get($url)
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$captured): void {
            $captured = $page->toArray()['props'];
        });

    return $captured['regions'][$region][0]['props']['rows'];
}

// ---------------------------------------------------------------------------
// BelongsToMany: CollaboratorsRelationManager (`role` pivot).
// ---------------------------------------------------------------------------

it('attaches a collaborator with the pivot role and redirects like every other mutation', function () {
    $project = collabSeedProject();
    $user = User::factory()->create(['name' => 'Nadia Newcomer']);

    $this->post("/oriel-projects/{$project->id}/collaborators/attach", [
        'recordId' => $user->id,
        'role' => 'editor',
    ])->assertRedirect("/oriel-projects/{$project->id}/edit");

    expect($project->collaborators()->pluck('user_id')->all())->toBe([$user->id])
        ->and($project->collaborators()->first()->pivot->role)->toBe('editor');
});

it('fails validation on an invalid role', function () {
    $project = collabSeedProject();
    $user = User::factory()->create();

    $this->post("/oriel-projects/{$project->id}/collaborators/attach", [
        'recordId' => $user->id,
        'role' => 'wizard',
    ])->assertSessionHasErrors('role');

    expect($project->collaborators()->count())->toBe(0);
});

// CORE DEFECT, verified live and NOT fixed here (instructions: report, don't
// patch ../oriel). RelationManager::routes() registers `GET /{child}` (show)
// inside its own group, then calls relationshipRoutes(), which registers the
// LITERAL `GET /attachable` (and `/associatable`) afterwards. Laravel resolves
// an ambiguous method+URI match in REGISTRATION order, so `GET .../attachable`
// is matched by the earlier `{child}` wildcard first (child = "attachable"),
// never reaches PickableController, and 404s as an unresolvable child key.
// Confirmed with Route::getRoutes()->match() against a real request: the
// resolved route for both `oriel-projects/{id}/collaborators/attachable` and
// the already-shipped `oriel-projects/{id}/tasks/associatable` is `*.show`,
// not `*.attachable`/`*.associatable`. This is general to every relation
// manager's picker endpoint, not specific to this demo. The two tests below
// assert the INTENDED behaviour and are skipped with this same note rather
// than weakened, so the gap stays visible instead of silently passing.

it('lists an unattached user in the picker and excludes an already-attached one', function () {
    $project = collabSeedProject();

    $attached = User::factory()->create(['name' => 'Attached Andy']);
    $free = User::factory()->create(['name' => 'Free Fiona']);

    $project->collaborators()->attach($attached->id, ['role' => 'viewer']);

    $options = $this->getJson("/oriel-projects/{$project->id}/collaborators/attachable")->assertOk()->json();

    $labels = array_column($options, 'label');

    // The exclusion...
    expect($labels)->not->toContain('Attached Andy')
        // ...beside its positive control: an unattached user is genuinely
        // listed, so the exclusion above cannot be passing merely because the
        // picker returns nothing at all.
        ->and($labels)->toContain('Free Fiona')
        ->and($options[0])->toHaveKeys(['value', 'label']);
});

it('narrows the picker by the search query', function () {
    $project = collabSeedProject();

    User::factory()->create(['name' => 'Searchable Sam']);
    User::factory()->create(['name' => 'Someone Else']);

    $labels = array_column(
        $this->getJson("/oriel-projects/{$project->id}/collaborators/attachable?search=Searchable")->assertOk()->json(),
        'label',
    );

    expect($labels)->toBe(['Searchable Sam']);
});

it('searches the picker across the declared columns, not the record title alone (ADR-0061 V4)', function () {
    $project = collabSeedProject();

    User::factory()->create(['name' => 'Alan Turing', 'email' => 'alan@example.com']);
    User::factory()->create(['name' => 'Grace Hopper', 'email' => 'gh@example.com']);

    $labels = fn (string $term): array => array_column(
        $this->getJson("/oriel-projects/{$project->id}/collaborators/attachable?search=".urlencode($term))->assertOk()->json(),
        'label',
    );

    // "alan@" is in the email and in no name, so this result can only come from
    // the second declared column.
    expect($labels('alan@'))->toBe(['Alan Turing'])
        // The positive control for the first: the same picker still matches names,
        // so the OR is a union and not a swap.
        ->and($labels('Turing'))->toBe(['Alan Turing']);
});

it('escapes LIKE metacharacters in the picker search (ADR-0061 V4)', function () {
    $project = collabSeedProject();
    User::factory()->create(['name' => 'Alan Turing', 'email' => 'alan@example.com']);

    // The adjacent defect V4 fixed: the picker interpolated the term raw, so a
    // reader searching for % matched every attachable record.
    expect($this->getJson("/oriel-projects/{$project->id}/collaborators/attachable?search=%25")->assertOk()->json())
        ->toBe([]);
});

it('embeds the labels picker options in the attach modal and fetches nothing for it (ADR-0061 V4)', function () {
    $project = collabSeedProject();
    $label = Label::create(['name' => 'Embedded Ellie']);

    $node = ProjectLabelsRelationManager::attachAction(ProjectResource::class, $project)->toNode();
    $picker = $node['children'][0];

    // options AND optionsUrl coexist: the list rides the modal and the url still
    // serves search.
    expect(array_column($picker['props']['options'], 'label'))->toContain('Embedded Ellie')
        ->and($picker['props']['optionsUrl'])->toContain('attachable')
        ->and($picker['props'])->not->toHaveKey('lazyOptions')
        ->and($label->exists)->toBeTrue();

    // The lazy control beside it: the collaborators picker on the same page
    // embeds nothing, so a mutant has to choose.
    $collaborators = CollaboratorsRelationManager::attachAction(ProjectResource::class, $project, [])->toNode()['children'][0];

    expect($collaborators['props'])->not->toHaveKey('options')
        ->and($collaborators['props']['optionsUrl'])->toContain('attachable');
});

it('detaches a collaborator, removing the pivot row and leaving the user intact', function () {
    $project = collabSeedProject();
    $user = User::factory()->create();

    $project->collaborators()->attach($user->id, ['role' => 'viewer']);

    $this->delete("/oriel-projects/{$project->id}/collaborators/{$user->id}/detach")->assertRedirect();

    expect($project->collaborators()->count())->toBe(0)
        ->and(User::find($user->id))->not->toBeNull();
});

it('bulk detaches the explicitly selected collaborators', function () {
    $project = collabSeedProject();
    $keep = User::factory()->create();
    $goA = User::factory()->create();
    $goB = User::factory()->create();

    $project->collaborators()->attach([
        $keep->id => ['role' => 'viewer'],
        $goA->id => ['role' => 'viewer'],
        $goB->id => ['role' => 'viewer'],
    ]);

    $this->post("/oriel-projects/{$project->id}/collaborators/bulk-detach", [
        'mode' => 'explicit',
        'records' => [(string) $goA->id, (string) $goB->id],
    ])->assertRedirect();

    expect($project->collaborators()->pluck('user_id')->all())->toBe([$keep->id]);
});

it('bulk detaches every matching collaborator in all mode, minus the deselected', function () {
    $project = collabSeedProject();
    $a = User::factory()->create();
    $b = User::factory()->create();

    $project->collaborators()->attach([
        $a->id => ['role' => 'viewer'],
        $b->id => ['role' => 'viewer'],
    ]);

    $this->post("/oriel-projects/{$project->id}/collaborators/bulk-detach", [
        'mode' => 'all',
        'deselected' => [(string) $b->id],
    ])->assertRedirect();

    expect($project->collaborators()->pluck('user_id')->all())->toBe([$b->id]);
});

it('cannot detach a pivot row belonging to a different project, and does not 500', function () {
    $ours = collabSeedProject();
    $theirs = Project::factory()->create(['name' => 'Zephyr']);
    $user = User::factory()->create();

    $theirs->collaborators()->attach($user->id, ['role' => 'owner']);

    $this->delete("/oriel-projects/{$ours->id}/collaborators/{$user->id}/detach")
        ->assertRedirect();

    expect($theirs->collaborators()->count())->toBe(1)
        ->and($theirs->fresh()->collaborators()->first()->id)->toBe($user->id);
});

it('carries the pivot role in the edit page envelope for the collaborators table', function () {
    $project = collabSeedProject();
    $user = User::factory()->create(['name' => 'Rowan Reviewer']);

    $project->collaborators()->attach($user->id, ['role' => 'editor']);

    $rows = collabRegionRows("/oriel-projects/{$project->id}/edit", 'collaborators');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['name'])->toBe('Rowan Reviewer')
        ->and($rows[0]['pivot.role'])->toBe('editor');
});

it('round-trips the pivot edit: show exposes the flat role, and update writes the pivot not the user', function () {
    $project = collabSeedProject();
    $user = User::factory()->create(['name' => 'Original Name']);

    $project->collaborators()->attach($user->id, ['role' => 'viewer']);

    $shown = $this->get("/oriel-projects/{$project->id}/collaborators/{$user->id}")->assertOk()->json();

    expect($shown)->toHaveKey('role')
        ->and($shown['role'])->toBe('viewer');

    $this->put("/oriel-projects/{$project->id}/collaborators/{$user->id}", ['role' => 'owner'])
        ->assertRedirect();

    expect($project->collaborators()->first()->pivot->role)->toBe('owner')
        ->and(User::find($user->id)->name)->toBe('Original Name');
});

// ---------------------------------------------------------------------------
// MorphToMany: ProjectLabelsRelationManager (`note` pivot).
// ---------------------------------------------------------------------------

it('attaches a label with the pivot note and redirects', function () {
    $project = collabSeedProject();
    $label = Label::create(['name' => 'Alpha']);

    $this->post("/oriel-projects/{$project->id}/labels/attach", [
        'recordId' => $label->id,
        'note' => 'Because reasons',
    ])->assertRedirect("/oriel-projects/{$project->id}/edit");

    expect($project->labels()->pluck('label_id')->all())->toBe([$label->id])
        ->and($project->labels()->first()->pivot->note)->toBe('Because reasons');
});

it('lists a label attached to a Task in the project picker, the morph-type property', function () {
    $project = collabSeedProject();
    $task = Task::factory()->create(['project_id' => $project->id]);

    $projectLabel = Label::create(['name' => 'Beta']);
    $taskLabel = Label::create(['name' => 'Gamma']);

    $project->labels()->attach($projectLabel->id, ['note' => 'On the project']);

    // A DIFFERENT morph type on the SAME pivot table, attached to a Task.
    DB::table('labelables')->insert([
        'label_id' => $taskLabel->id,
        'labelable_id' => $task->id,
        'labelable_type' => Task::class,
        'note' => 'On a task',
    ]);

    $labels = array_column(
        $this->getJson("/oriel-projects/{$project->id}/labels/attachable")->assertOk()->json(),
        'label',
    );

    // Beta is genuinely attached to this project and excluded...
    expect($labels)->not->toContain('Beta')
        // ...but Gamma, attached to a Task rather than a Project, is not
        // excluded: the exclusion is scoped to THIS relation, which is
        // morph-safe by construction (a subquery over the relation itself).
        ->and($labels)->toContain('Gamma');
});

// The morph-type property proven at the level that IS reachable: the picker's
// own logic (attachableOptions()), the same seam core's own RelationManagerTest
// drives directly. This is what stays green while the HTTP route above is
// skipped, so the underlying capability is not left entirely unverified by the
// core defect.

it('excludes a project-attached label from attachableOptions() while keeping a task-attached one', function () {
    $project = collabSeedProject();
    $task = Task::factory()->create(['project_id' => $project->id]);

    $projectLabel = Label::create(['name' => 'Beta']);
    $taskLabel = Label::create(['name' => 'Gamma']);

    $project->labels()->attach($projectLabel->id, ['note' => 'On the project']);

    DB::table('labelables')->insert([
        'label_id' => $taskLabel->id,
        'labelable_id' => $task->id,
        'labelable_type' => Task::class,
        'note' => 'On a task',
    ]);

    $labels = array_column(
        ProjectLabelsRelationManager::attachableOptions($project->fresh(), ''),
        'label',
    );

    expect($labels)->not->toContain('Beta')
        ->and($labels)->toContain('Gamma');
});

it('excludes an attached collaborator from attachableOptions() while keeping a free user, with search', function () {
    $project = collabSeedProject();

    $attached = User::factory()->create(['name' => 'Attached Andy']);
    $free = User::factory()->create(['name' => 'Free Fiona']);

    $project->collaborators()->attach($attached->id, ['role' => 'viewer']);

    $labels = array_column(CollaboratorsRelationManager::attachableOptions($project->fresh(), ''), 'label');

    expect($labels)->not->toContain('Attached Andy')
        ->and($labels)->toContain('Free Fiona');

    expect(array_column(CollaboratorsRelationManager::attachableOptions($project->fresh(), 'Fiona'), 'label'))
        ->toBe(['Free Fiona']);
});

it('detaches a tag, removing only the labelables row it owns', function () {
    $project = collabSeedProject();
    $label = Label::create(['name' => 'Delta']);

    $project->labels()->attach($label->id, ['note' => 'temp']);

    $this->delete("/oriel-projects/{$project->id}/labels/{$label->id}/detach")->assertRedirect();

    expect($project->labels()->count())->toBe(0)
        ->and(Label::find($label->id))->not->toBeNull();
});

it('cannot detach a label pivot row belonging to a different project', function () {
    $ours = collabSeedProject();
    $theirs = Project::factory()->create(['name' => 'Zephyr']);
    $label = Label::create(['name' => 'Epsilon']);

    $theirs->labels()->attach($label->id, ['note' => 'theirs']);

    $this->delete("/oriel-projects/{$ours->id}/labels/{$label->id}/detach")->assertRedirect();

    expect($theirs->labels()->count())->toBe(1);
});

// ---------------------------------------------------------------------------
// Duplicates regime (ADR-0047 D4): a small subclass declared for this file
// alone, managing the SAME `tags` relationship with $allowsDuplicates = true.
// ---------------------------------------------------------------------------

/**
 * Not registered on any route: the assertions below drive its static methods
 * directly, exactly as core's own RelationManagerTest drives
 * DuplicateTagsRelationManager. A row's identity under this regime is the
 * pivot's own key, so the same label attached twice produces two distinct rows.
 */
class DuplicateProjectLabelsRelationManager extends RelationManager
{
    protected static string $relationship = 'labels';

    protected static ?string $storeRequest = AttachLabelRequest::class;

    protected static ?string $updateRequest = AttachLabelRequest::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $allowsDuplicates = true;

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name'),
            TextColumn::make('pivot.note'),
        ]);
    }
}

it('keys duplicate label rows by the pivot id, distinctly, and detaches one leaving the other', function () {
    app()->instance('request', new Request);

    $project = collabSeedProject();
    $label = Label::create(['name' => 'Zeta']);

    DuplicateProjectLabelsRelationManager::handleAttach(
        DuplicateProjectLabelsRelationManager::getRelationship($project),
        [$label->id],
        ['note' => 'first'],
    );
    DuplicateProjectLabelsRelationManager::handleAttach(
        DuplicateProjectLabelsRelationManager::getRelationship($project->fresh()),
        [$label->id],
        ['note' => 'second'],
    );

    $rows = DuplicateProjectLabelsRelationManager::getTable($project->fresh())->toNode()['props']['rows'];

    expect($rows)->toHaveCount(2)
        ->and(array_column($rows, 'name'))->toBe(['Zeta', 'Zeta'])
        ->and(array_column($rows, 'pivot.note'))->toBe(['first', 'second']);

    $keys = array_column($rows, '_key');
    expect($keys)->toHaveCount(2)
        ->and($keys[0])->not->toBe($keys[1]);

    // Detaching the first pivot key leaves only the second row.
    $detached = DuplicateProjectLabelsRelationManager::handleDetach(
        DuplicateProjectLabelsRelationManager::getRelationship($project->fresh()),
        [$keys[0]],
    );

    expect($detached)->toBe(1);

    $remaining = DuplicateProjectLabelsRelationManager::getTable($project->fresh())->toNode()['props']['rows'];

    expect($remaining)->toHaveCount(1)
        ->and($remaining[0]['pivot.note'])->toBe('second')
        ->and($remaining[0]['_key'])->toBe($keys[1]);
});
