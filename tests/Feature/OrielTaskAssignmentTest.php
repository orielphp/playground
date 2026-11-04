<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Page;

/*
 * The Tasks resource's polymorphic picker: a Person type searched through the options route, a
 * Team type embedded. The route takes the chosen type as `type` and resolves it against the
 * declared aliases only, which here are the two models' class names (no morph map).
 */

/**
 * @param  array<string, mixed>  $node
 * @return array<string, mixed>|null
 */
function assignmentField(array $node, string $name): ?array
{
    if (($node['props']['name'] ?? null) === $name) {
        return $node;
    }

    foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
        foreach ($children as $child) {
            $found = assignmentField($child, $name);

            if ($found !== null) {
                return $found;
            }
        }
    }

    return null;
}

function assignmentTask(?User $assignee = null): Task
{
    return Task::factory()->create([
        'project_id' => Project::factory()->create()->id,
        'assignable_type' => $assignee === null ? null : User::class,
        'assignable_id' => $assignee?->id,
    ]);
}

it('searches people through the options route with the chosen type as the discriminator', function () {
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.test']);
    User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.test']);

    $this->getJson('/oriel-tasks/options/assignable_id?type='.urlencode(User::class).'&search=ada')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.label', 'Ada Lovelace');

    // The declared search columns include email.
    $this->getJson('/oriel-tasks/options/assignable_id?type='.urlencode(User::class).'&search=grace%40')
        ->assertOk()
        ->assertJsonPath('0.label', 'Grace Hopper');
});

it('refuses a discriminator that is not a declared model type', function (string $type) {
    User::factory()->create(['name' => 'Ada Lovelace']);

    $this->getJson('/oriel-tasks/options/assignable_id?search=ada'.$type)->assertNotFound();
})->with([
    'missing' => [''],
    'empty' => ['&type='],
    'a class nobody declared' => ['&type='.urlencode(Project::class)],
    'a table name' => ['&type=users'],
    'the embedded type' => ['&type='.urlencode(Team::class)],
]);

it('draws the record selector with the discriminated url and the stored person labelled on edit', function () {
    // More people than any first page, the stored one sorted last, so the label cannot come from a
    // list.
    User::factory()->count(60)->create();
    $zed = User::factory()->create(['name' => 'Zed Last']);
    $task = assignmentTask($zed);

    $this->get("/oriel-tasks/{$task->id}/edit")
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use ($zed): void {
            $key = assignmentField($page->toArray()['props']['envelope']['schema'], 'assignable_id');

            expect($key['props']['optionsUrl'])->toBe('/oriel-tasks/options/assignable_id/'.Task::query()->value('id').'?type='.rawurlencode(User::class))
                ->and($key['props']['selectedOptions'])->toBe([['value' => $zed->id, 'label' => 'Zed Last']])
                ->and($key['props']['options'])->toBe([]);
        });
});

it('embeds the teams and carries no url once the type is Team', function () {
    Team::factory()->create(['name' => 'Platform']);
    $task = assignmentTask();
    $task->update(['assignable_type' => Team::class, 'assignable_id' => Team::query()->value('id')]);

    $this->get("/oriel-tasks/{$task->id}/edit")
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page): void {
            $key = assignmentField($page->toArray()['props']['envelope']['schema'], 'assignable_id');

            expect($key['props'])->not->toHaveKey('optionsUrl')
                ->and(array_column($key['props']['options'], 'label'))->toContain('Platform');
        });
});

it('saves a person found by search, and refuses a key the chosen type does not have', function () {
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $task = assignmentTask();

    $this->put("/oriel-tasks/{$task->id}", ['assignable_type' => User::class, 'assignable_id' => $ada->id + 1000])
        ->assertSessionHasErrors('assignable_id');

    expect($task->refresh()->assignable_id)->toBeNull();

    $this->put("/oriel-tasks/{$task->id}", ['assignable_type' => User::class, 'assignable_id' => $ada->id])
        ->assertSessionHasNoErrors();

    expect($task->refresh()->assignable_id)->toBe($ada->id)
        ->and($task->assignable_type)->toBe(User::class);
});

it('clears the stored key when the type switches, which the form is told to write', function () {
    $task = assignmentTask(User::factory()->create(['name' => 'Zzed Stored']));
    $team = Team::factory()->create(['name' => 'Platform']);

    $response = test()->postJson("/oriel-tasks/{$task->id}/edit/_oriel/reactive", [
        Page::REACTIVE_KEY => [
            'state' => ['assignable_type' => Team::class, 'assignable_id' => 99],
            'updated' => 'assignable_type',
            Page::REACTIVE_FORM_KEY => "/oriel-tasks/{$task->id}",
        ],
    ], ['X-Inertia' => 'true']);

    $form = collect($response->json('props.envelope.schema.children'))->firstWhere('type', 'form');
    $key = assignmentField($form, 'assignable_id');

    expect($form['props']['reactiveWrites'])->toBe(['assignable_id'])
        ->and($key['props'])->not->toHaveKey('default')
        ->and($key['props']['options'])->toBe([['value' => $team->id, 'label' => 'Platform']]);
});

it('reads a locked type selector from the stored record when the reactive POST forges the type', function () {
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    Team::factory()->create(['name' => 'Platform']);
    $task = assignmentTask($ada);

    $post = fn (array $state) => test()->postJson("/oriel-tasks-locked/{$task->id}/edit/_oriel/reactive", [
        Page::REACTIVE_KEY => [
            'state' => $state,
            'updated' => 'assignable_id',
            Page::REACTIVE_FORM_KEY => "/oriel-tasks-locked/{$task->id}",
        ],
    ], ['X-Inertia' => 'true']);

    $key = function ($response) {
        $form = collect($response->json('props.envelope.schema.children'))->firstWhere('type', 'form');

        return assignmentField($form, 'assignable_id')['props'];
    };

    $forged = $key($post(['assignable_type' => Team::class, 'assignable_id' => $ada->id]));
    $honest = $key($post(['assignable_type' => User::class, 'assignable_id' => $ada->id]));

    expect($forged['optionsUrl'])->toContain('type='.urlencode(User::class))
        ->and($forged['optionsUrl'])->not->toContain(urlencode(Team::class))
        ->and($forged['selectedOptions'])->toBe($honest['selectedOptions'])
        ->and($forged['selectedOptions'][0]['label'])->toBe('Ada Lovelace');
});

it('leaves a locked type selector open on create, and gives the record selector an options url with the type and no record once a type is chosen', function () {
    $form = function (array $props) {
        return collect($props['envelope']['schema']['children'])->firstWhere('type', 'form');
    };

    $this->get('/oriel-tasks-locked/create')
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use ($form): void {
            $schema = $form($page->toArray()['props']);

            $type = assignmentField($schema, 'assignable_type');
            $key = assignmentField($schema, 'assignable_id');

            expect($type)->not->toBeNull()
                ->and($key)->not->toBeNull()
                ->and($type['props'])->not->toHaveKey('disabled')
                ->and($key['props']['disabled'])->toBeTrue();
        });

    $response = $this->postJson('/oriel-tasks-locked/create/_oriel/reactive', [
        Page::REACTIVE_KEY => [
            'state' => ['assignable_type' => User::class, 'assignable_id' => null],
            'updated' => 'assignable_type',
            Page::REACTIVE_FORM_KEY => '/oriel-tasks-locked',
        ],
    ], ['X-Inertia' => 'true']);

    $key = assignmentField($form($response->json('props')), 'assignable_id');

    expect($key)->not->toBeNull();

    $key = $key['props'];

    expect($key)->not->toHaveKey('disabled')
        ->and($key['optionsUrl'])->toBe('/oriel-tasks-locked/options/assignable_id?type='.rawurlencode(User::class));
});
