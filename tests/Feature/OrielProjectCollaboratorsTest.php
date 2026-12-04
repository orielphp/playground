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
 * Attach/detach and pivot data over the two demos this playground ships,
 * CollaboratorsRelationManager (BelongsToMany, pivot `role`) and ProjectLabelsRelationManager
 * (MorphToMany, pivot `note`), plus a duplicates regime declared inline for the tags relationship.
 *
 * Helpers carry a collab prefix because Pest loads test files independently and a helper defined
 * in a sibling file is not available here.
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

/** The rows a named region's lazy manager draws once in view. */
function collabRegionRows(string $url, string $region): array
{
    return shopManager($url, $region)[0]['props']['rows'];
}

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

// The picker's literal `/attachable` segment must reach PickableController rather than match the
// bare `GET /{child}` show route as a child key.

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

    // A % in the term matches literally, not every attachable record.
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

it('draws attach and attach another on the collaborators modal and hides it on the labels modal', function () {
    $project = collabSeedProject();

    $attachOn = fn (string $manager): array => collect($manager::getTable($project)->toNode()['props']['headerActions'])
        ->first(fn (array $action): bool => str_starts_with($action['props']['label'], 'Attach'));

    expect($attachOn(CollaboratorsRelationManager::class)['slots']['modal-footer-actions'][0]['key'])->toBe('attachAnother')
        ->and($attachOn(ProjectLabelsRelationManager::class)['slots'] ?? [])->not->toHaveKey('modal-footer-actions');
});

it('detaches a collaborator, removing the pivot row and leaving the user intact', function () {
    $project = collabSeedProject();
    $user = User::factory()->create();

    $project->collaborators()->attach($user->id, ['role' => 'viewer']);

    $this->delete("/oriel-projects/{$project->id}/collaborators/{$user->id}/detach")->assertRedirect();

    expect($project->collaborators()->count())->toBe(0)
        ->and(User::find($user->id))->not->toBeNull();
});

// ALIGN-3: the single detach ends as the drawn action ends it. The showcase sets no wording of its own, so the reader gets the fixed toast and the project's page, and the next page the reader receives carries it.
it('answers a collaborator detach with the Detached toast and the project\'s page', function () {
    $project = collabSeedProject();
    $user = User::factory()->create();
    $project->collaborators()->attach($user->id, ['role' => 'viewer']);

    $this->from("/oriel-projects/{$project->id}/edit")->delete("/oriel-projects/{$project->id}/collaborators/{$user->id}/detach")->assertRedirect();

    $this->get("/oriel-projects/{$project->id}/edit")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('oriel.notifications', 1)
        ->where('oriel.notifications.0.title', 'Detached'));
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

// The morph-type property at the picker's own logic (attachableOptions()), the same seam core's
// own RelationManagerTest drives directly.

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

// Duplicates regime: a small subclass declared for this file alone, managing the same `tags`
// relationship with $allowsDuplicates = true.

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

// Security audit L8 (ADR-0123 D3), as the tasks suite pins its read: the edit modals' prefill reads
// return only what each modal draws.
it('prefills the collaborator edit modal with only the role it draws', function () {
    $project = collabSeedProject();
    $user = User::factory()->create();
    $project->collaborators()->attach($user->id, ['role' => 'editor']);

    expect($this->getJson("/oriel-projects/{$project->id}/collaborators/{$user->id}")->assertOk()->json())
        ->toBe(['role' => 'editor']);
});

it('prefills the project label edit modal with only the note it draws', function () {
    $project = collabSeedProject();
    $label = Label::create(['name' => 'Beta']);
    $project->labels()->attach($label->id, ['note' => 'On the project']);

    expect($this->getJson("/oriel-projects/{$project->id}/labels/{$label->id}")->assertOk()->json())
        ->toBe(['note' => 'On the project']);
});

it('serves the labels table with no pagination block and the collaborators table with its cap of two', function () {
    $project = collabSeedProject();
    $url = "/oriel-projects/{$project->id}/edit";

    // The positive control: the tasks table beside it on the same page still carries a block.
    expect(shopManager($url, 'labels')[0]['props'])->not->toHaveKey('pagination')
        ->and(shopManager($url, 'tasks')[0]['props'])->toHaveKey('pagination')
        ->and(shopManager($url, 'collaborators')[0]['props']['maxSelectableRecords'])->toBe(2);
});

it('bulk detaches the selected collaborators and deletes none of the users', function () {
    $project = collabSeedProject();
    [$keep, $goA, $goB] = User::factory()->count(3)->create()->all();

    $project->collaborators()->attach([$keep->id => ['role' => 'viewer'], $goA->id => ['role' => 'viewer'], $goB->id => ['role' => 'viewer']]);

    $this->post("/oriel-projects/{$project->id}/collaborators/bulk-detach", [
        'mode' => 'explicit',
        'records' => [(string) $goA->id, (string) $goB->id],
    ])->assertRedirect();

    expect($project->collaborators()->count())->toBe(1)
        ->and(User::query()->whereKey([$keep->id, $goA->id, $goB->id])->count())->toBe(3);
});

it('attaches a task\'s label over the morph pivot and lists it on the project with its note', function () {
    $project = collabSeedProject();
    $task = Task::factory()->create(['project_id' => $project->id]);
    $research = Label::create(['name' => 'Research']);
    $task->labels()->attach($research->id, ['note' => 'On a task']);

    expect(array_column($this->getJson("/oriel-projects/{$project->id}/labels/attachable?search=Research")->assertOk()->json(), 'value'))->toContain($research->id);

    $this->post("/oriel-projects/{$project->id}/labels/attach", ['recordId' => $research->id, 'note' => 'Follow up next week'])->assertRedirect();

    $row = collect(collabRegionRows("/oriel-projects/{$project->id}/edit", 'labels'))->firstWhere('name', 'Research');

    expect($row)->not->toBeNull()
        ->and($row['pivot.note'] ?? null)->toBe('Follow up next week');
});

it('leaves no collaborator or label row behind when a project is force deleted', function (): void {
    $project = collabSeedProject();
    $task = Task::factory()->create(['project_id' => $project->id]);
    $kept = Project::factory()->create();
    $label = Label::query()->create(['name' => 'Urgent']);

    foreach ([$project, $kept] as $each) {
        $each->collaborators()->attach(User::factory()->create(), ['role' => 'viewer']);
        $each->labels()->attach($label);
    }

    $task->labels()->attach($label);

    $project->forceDelete();

    // The label counts the table select page prints: one live record uses it.
    expect(DB::table('project_user')->count())->toBe(1)
        ->and(DB::table('labelables')->where('label_id', $label->id)->count())->toBe(1)
        ->and(DB::table('labelables')->where('labelable_id', $kept->id)->count())->toBe(1);
});
