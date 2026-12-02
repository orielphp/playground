<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Models\User;
use Oriel\Oriel\Page;

// Decision D1 (2026-12-02): an open demo reads, finds and assigns demo people only. An account that
// can sign in is never offered, and a hand-posted account id is never accepted as a new owner or
// reviewer. Each refusal sits beside the positive control that proves the request can land.

/** @return array<string, mixed> */
function peopleProject(array $people): array
{
    return ['name' => 'People', 'status' => 'planned', ...$people];
}

it('refuses a hand posted account as a new owner or reviewer, and accepts a demo person', function (string $field): void {
    $account = User::factory()->account()->create();
    $person = User::factory()->create();

    $this->post(route('projects.store'), peopleProject([$field => $account->id]))->assertSessionHasErrors($field);
    expect(Project::query()->where('name', 'People')->exists())->toBeFalse();

    $this->post(route('projects.store'), peopleProject([$field => $person->id]))->assertSessionHasNoErrors();
    expect(Project::query()->where('name', 'People')->value($field))->toBe($person->id);
})->with(['owner_id', 'reviewer_id']);

it('keeps the owner or reviewer an account-held project already has, and refuses another account in its place', function (string $field): void {
    $kept = User::factory()->account()->create();
    $other = User::factory()->account()->create();
    $project = Project::factory()->create([$field => $kept->id]);

    $this->put(route('projects.update', $project), peopleProject([$field => $kept->id]))->assertSessionHasNoErrors();
    $this->put(route('projects.update', $project), peopleProject([$field => $other->id]))->assertSessionHasErrors($field);

    expect($project->fresh()->{$field})->toBe($kept->id);
})->with(['owner_id', 'reviewer_id']);

it('accepts the signed in reader\'s own account as an owner', function (): void {
    $reader = User::factory()->account()->create();
    $this->actingAs($reader);

    $this->post(route('projects.store'), peopleProject(['owner_id' => $reader->id]))->assertSessionHasNoErrors();

    expect(Project::query()->where('name', 'People')->value('owner_id'))->toBe($reader->id);
});

it('offers demo people only in the reviewer select, the reviewer cell and the person picker', function (): void {
    User::factory()->create(['name' => 'Demo Dana']);
    User::factory()->account()->create(['name' => 'Account Ada']);
    $project = Project::factory()->create();

    $select = findFirstNodeNamed(shopProps('/oriel-projects/create')['envelope']['schema'], 'select', 'reviewer_id');
    $person = findFirstNodeNamed(test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        'X-Inertia-Partial-Data' => 'envelope',
        'X-Inertia-Partial-Component' => config('oriel.inertia.page_component'),
    ])->postJson('/oriel-reactive/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [
        'state' => ['assignable_type' => User::class, 'assignable_id' => null],
        'updated' => 'assignable_type',
        Page::REACTIVE_FORM_KEY => '/oriel-reactive/assign',
    ]])->assertOk()->json('props.envelope.schema'), 'select', 'assignable_id');
    $cell = $this->getJson("/oriel-projects/{$project->id}/reviewer-options")->assertOk()->json();

    expect(array_column($select['props']['options'], 'label'))->toBe(['Demo Dana'])
        ->and(array_column($cell, 'label'))->toBe(['Demo Dana'])
        ->and(array_column($person['props']['options'], 'label'))->toBe(['Demo Dana']);

    $this->patchJson("/oriel-projects/{$project->id}/cell", ['column' => 'reviewer_id', 'value' => User::query()->where('name', 'Account Ada')->value('id')])->assertStatus(422);
});
