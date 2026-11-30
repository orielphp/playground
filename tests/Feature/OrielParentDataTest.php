<?php

use App\Models\Project;
use App\Models\Task;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Page;

// The demo's handlers read the parent's raw state, which is whatever the reader's client posted.
it('suggests a code from a parent title that is not a string, rather than failing', function (): void {
    Project::factory()->create(['name' => 'Renderer audit']);

    $this->from('/oriel-parent-data')
        ->post('/oriel-parent-data/code', [
            'prefix' => 'QRR',
            MountedAction::REQUEST_KEY => [['key' => 'plan-task', 'state' => ['title' => ['deep' => ['x' => 1]]]]],
        ])
        ->assertRedirect('/oriel-parent-data');
});

it('refuses a draft with no parent open', function (): void {
    $this->post('/oriel-parent-data/draft', [])->assertStatus(409);
});

/*
 * "Request a review" validates the parent in mountUsing(), on the mount pass its click sends
 * before its modal opens.
 */
function reviewMountPass(mixed $test, array $parentState): mixed
{
    return $test->post('/oriel-parent-data/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [
        'state' => ['reviewer' => '', 'subject' => ''],
        'updated' => null,
        Page::REACTIVE_ACTION_KEY => 'request-review',
        Page::REACTIVE_PARENTS_KEY => [['key' => 'plan-task', 'state' => $parentState]],
        Page::REACTIVE_OPENING_KEY => ['reviewer', 'subject'],
        Page::REACTIVE_MOUNTING_KEY => true,
    ]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ]);
}

it('declines to open the review modal for a parent with no title, keying the error by its place in the chain', function (): void {
    Project::factory()->create(['name' => 'Renderer audit']);

    $scope = reviewMountPass($this, ['title' => '', 'code' => ''])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect($scope['props']['mountErrors']['_oriel_parents.0.title'])->toBe('The title field is required.')
        ->and($scope)->not->toHaveKey('children');
});

it('opens the review modal on a valid parent, its subject drawn from the parent\'s title', function (): void {
    Project::factory()->create(['name' => 'Renderer audit']);

    $scope = reviewMountPass($this, ['title' => 'Audit fonts', 'code' => ''])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect($scope['props'])->not->toHaveKey('mountErrors')
        ->and(collect($scope['children'])->firstWhere('props.name', 'subject')['props']['default'])->toBe('Review: Audit fonts');
});

it('judges the parent again when the review is submitted, and writes nothing', function (): void {
    Project::factory()->create(['name' => 'Renderer audit']);
    $tasks = Task::query()->count();

    $this->from('/oriel-parent-data')
        ->post('/oriel-parent-data/review', ['reviewer' => 'Ada', 'subject' => 'Review: x', MountedAction::REQUEST_KEY => [['key' => 'plan-task', 'state' => ['title' => '']]]])
        ->assertRedirect('/oriel-parent-data')
        ->assertSessionHasErrors(['_oriel_parents.0.title']);

    $this->from('/oriel-parent-data')
        ->post('/oriel-parent-data/review', ['reviewer' => 'Ada', 'subject' => 'Review: Audit fonts', MountedAction::REQUEST_KEY => [['key' => 'plan-task', 'state' => ['title' => 'Audit fonts']]]])
        ->assertRedirect('/oriel-parent-data')
        ->assertSessionHasNoErrors();

    expect(Task::query()->count())->toBe($tasks);
});

it('refuses a review with no parent open', function (): void {
    $this->post('/oriel-parent-data/review', ['reviewer' => 'Ada', 'subject' => 'x'])->assertStatus(409);
});

it('opens the nested code modal with the prefix the server computes from the parent\'s title', function (?string $title, string $prefix): void {
    $scope = $this->post('/oriel-parent-data/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [
        'state' => ['prefix' => ''],
        'updated' => null,
        Page::REACTIVE_ACTION_KEY => 'suggest-code',
        Page::REACTIVE_PARENTS_KEY => [['key' => 'plan-task', 'state' => ['title' => $title, 'code' => '']]],
        Page::REACTIVE_OPENING_KEY => ['prefix'],
        Page::REACTIVE_MOUNTING_KEY => true,
    ]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect(collect($scope['children'])->firstWhere('props.name', 'prefix')['props']['default'])->toBe($prefix);
})->with([
    'a title' => ['Quarterly render report', 'QRR'],
    'no title' => [null, 'TSK'],
]);
